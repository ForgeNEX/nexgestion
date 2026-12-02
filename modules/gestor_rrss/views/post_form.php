<?php
// gestor_rrss · vista rrss_post_form — COMPOSER multi-red: editor a la
// izquierda, previews por plataforma + validación en vivo + texto adaptado a la
// derecha. Un único form POST clásico a post_save (submit_mode distingue
// borrador/programar/publicar/aprobar); el flash del router informa.
require_once __DIR__ . '/../includes/ui.php';
require_once __DIR__ . '/../includes/formats.php';

$marca = gr_shell_open($pdo, ['active' => 'rrss_posts', 'require_brand' => true]);
if ($marca === false) { return; }
$marcaId = (int) $marca['id'];

// ── Cuentas conectadas publicables de la marca ──────────────────────────────
$st = $pdo->prepare("SELECT * FROM gr_cuentas WHERE marca_id = ? AND estado = 'conectada' ORDER BY plataforma, id");
$st->execute([$marcaId]);
$cuentas = [];
foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $c) {
    $pl = gr_platform((string) $c['plataforma']);
    if ($pl && in_array('publish', $pl['capacidades'], true)) { $cuentas[] = $c; }
}

// ── Post a editar (opcional) ────────────────────────────────────────────────
$post = null;
$destSel = [];
$adaptaciones = [];
$editId = (int) ($_GET['id'] ?? 0);
if ($editId > 0) {
    $q = $pdo->prepare('SELECT * FROM gr_posts WHERE id = ? AND marca_id = ?');
    $q->execute([$editId, $marcaId]);
    $post = $q->fetch(PDO::FETCH_ASSOC) ?: null;
    if (!$post) {
        echo '<div class="rounded-xl px-4 py-3 text-sm" style="background:#fee2e2;color:#b91c1c">Publicación no encontrada en la marca activa.</div>';
        gr_shell_close();
        return;
    }
    if (!in_array($post['estado'], ['borrador', 'programado', 'rechazado', 'pendiente_aprobacion'], true)) {
        echo '<div class="rounded-xl border bg-white p-6 text-sm" style="color:#475569">';
        echo 'La publicación #' . (int) $post['id'] . ' está en estado ' . gr_badge((string) $post['estado'])
           . ' y ya no es editable. Puedes duplicarla desde la lista para crear una nueva versión.';
        echo ' <a href="router.php?view=rrss_posts" style="color:var(--gr-primary);font-weight:600" hx-get="router.php?view=rrss_posts" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true">Volver a publicaciones</a></div>';
        gr_shell_close();
        return;
    }
    $dq = $pdo->prepare('SELECT d.cuenta_id, d.texto_adaptado, c.plataforma
                         FROM gr_post_destinos d JOIN gr_cuentas c ON c.id = d.cuenta_id WHERE d.post_id = ?');
    $dq->execute([$editId]);
    foreach ($dq->fetchAll(PDO::FETCH_ASSOC) as $d) {
        $destSel[] = (int) $d['cuenta_id'];
        if (!empty($d['texto_adaptado'])) { $adaptaciones[$d['plataforma']] = (string) $d['texto_adaptado']; }
    }
}

// Fecha precargada desde el calendario (?fecha=YYYY-MM-DD)
$schedValue = '';
if ($post && !empty($post['scheduled_at'])) {
    $schedValue = date('Y-m-d\TH:i', (int) strtotime((string) $post['scheduled_at']));
} elseif (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_GET['fecha'] ?? ''))) {
    $schedValue = $_GET['fecha'] . 'T10:00';
}

// ── Specs/ratios/límites por plataforma presente ────────────────────────────
$parseRatio = static function ($str, string $def): string {
    if (is_string($str) && preg_match('/(\d+(?:\.\d+)?)\s*:\s*(\d+(?:\.\d+)?)/', $str, $m)) {
        return $m[1] . ' / ' . $m[2];
    }
    return $def;
};
$platCfg = [];
foreach ($cuentas as $c) {
    $plat = (string) $c['plataforma'];
    if (isset($platCfg[$plat])) { continue; }
    $sp = gr_format_specs($pdo, $plat);
    $pl = gr_platform($plat);
    $platCfg[$plat] = [
        'nombre' => $pl['nombre'], 'color' => $pl['color'], 'icono' => $pl['icono'],
        'ratio_imagen' => $parseRatio($sp['feed']['ratio'] ?? $sp['imagen']['ratio'] ?? $sp['pin']['ratio'] ?? $sp['link']['ratio'] ?? null, '1 / 1'),
        'ratio_video'  => $parseRatio($sp['reels']['ratio'] ?? $sp['video']['ratio'] ?? $sp['shorts']['ratio'] ?? null, '9 / 16'),
        'max_texto' => (int) ($sp['max_texto'] ?? 0),
        'max_hashtags' => (int) ($sp['max_hashtags'] ?? 0),
        'hashtags_optimos' => (int) ($sp['hashtags_optimos'] ?? 0),
        'recomendaciones' => (string) ($sp['recomendaciones'] ?? ''),
    ];
}

$cfg = [
    'cuentas' => array_map(static fn($c) => [
        'id' => (int) $c['id'], 'plataforma' => (string) $c['plataforma'],
        'nombre' => (string) ($c['nombre_cuenta'] ?? ''), 'handle' => (string) ($c['handle'] ?? ''),
        'avatar' => (string) ($c['avatar_url'] ?? ''),
    ], $cuentas),
    'plats' => $platCfg,
    'sugeridos' => gr_json_dec($marca['hashtags_json'] ?? '[]'),
    'post' => [
        'id' => $post ? (int) $post['id'] : 0,
        'texto' => (string) ($post['texto'] ?? ''),
        'link' => (string) ($post['link'] ?? ''),
        'ubicacion' => (string) ($post['ubicacion'] ?? ''),
        'tipo' => (string) ($post['tipo'] ?? 'imagen'),
        'hashtags' => $post ? gr_json_dec($post['hashtags_json'] ?? '[]') : [],
        'menciones' => $post ? gr_json_dec($post['menciones_json'] ?? '[]') : [],
        'media' => $post ? gr_json_dec($post['media_json'] ?? '[]') : [],
        'cuentas' => $destSel,
        'adaptaciones' => (object) $adaptaciones,
    ],
    'urls' => [
        'validate' => 'router.php?view=rrss_post_form&action=post_validate',
        'adapt'    => 'router.php?view=rrss_post_form&action=ia_adapt',
        'generate' => 'router.php?view=rrss_post_form&action=ia_generate',
        'upload'   => 'router.php?view=rrss_post_form&action=post_media_upload',
    ],
];

$inp = 'width:100%;border:1px solid #e2e8f0;border-radius:10px;padding:8px 10px;font-size:14px;color:#1e293b;background:#fff';
$lbl = 'display:block;font-size:12px;font-weight:600;color:#64748b;margin:12px 0 4px';
$saveUrl = 'router.php?view=rrss_post_form&action=post_save' . ($post ? '&id=' . (int) $post['id'] : '');
?>
<div id="gr-composer">
<style>
    #gr-composer .gr-card{border:1px solid #e2e8f0;border-radius:14px;background:#fff;padding:16px}
    #gr-composer .gr-chip{display:inline-flex;align-items:center;gap:4px;border-radius:9999px;padding:3px 10px;font-size:12px;background:#eef2ff;color:#4338ca}
    #gr-composer .gr-chip button{border:0;background:none;cursor:pointer;color:inherit;font-size:13px;line-height:1;padding:0}
    #gr-composer .gr-iabtn{display:inline-flex;align-items:center;gap:6px;border:1px solid #e2e8f0;border-radius:10px;background:#faf5ff;color:#7e22ce;padding:6px 12px;font-size:13px;cursor:pointer}
    #gr-composer .gr-tab-btn{display:inline-flex;align-items:center;gap:6px;border-radius:10px 10px 0 0;padding:8px 12px;font-size:13px;border:1px solid transparent;cursor:pointer;background:none;color:#64748b}
    #gr-composer .gr-tab-btn[aria-selected="true"]{background:#fff;border-color:#e2e8f0;border-bottom-color:#fff;color:#1e293b;font-weight:600}
    @media (max-width: 980px){ #gr-composer-grid{grid-template-columns:1fr !important} }
</style>

<div class="flex items-center gap-2 mb-4">
    <a href="router.php?view=rrss_posts" class="inline-flex items-center gap-1 text-sm" style="color:#64748b" hx-get="router.php?view=rrss_posts" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true">
        <i data-lucide="arrow-left" style="width:15px;height:15px"></i>Publicaciones</a>
    <h2 class="text-lg font-semibold" style="color:#1e293b">
        <?= $post ? 'Editar publicación #' . (int) $post['id'] . ' (' . s(gr_badge_estado((string) $post['estado'])[0]) . ')' : 'Nueva publicación multi-red' ?>
    </h2>
    <?php if ($cuentas): ?><div class="ml-auto"><?= gr_guide_button('composer') ?></div><?php endif; ?>
</div>

<?php if (!$cuentas): ?>
    <div class="rounded-xl border bg-white p-6 text-sm" style="color:#475569">
        La marca no tiene cuentas conectadas con capacidad de publicación.
        <a href="router.php?view=rrss_cuentas" style="color:var(--gr-primary);font-weight:600" hx-get="router.php?view=rrss_cuentas" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true">Conecta cuentas primero</a>.
    </div>
<?php echo '</div>'; gr_shell_close(); return; endif; ?>

<script type="application/json" id="gr-composer-cfg"><?= json_encode($cfg, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>

<form id="gr-composer-form" method="post" action="<?= s($saveUrl) ?>"
      hx-post="<?= s($saveUrl) ?>" hx-target="#main-content" hx-swap="innerHTML">
    <input type="hidden" name="id" value="<?= $post ? (int) $post['id'] : 0 ?>">
    <input type="hidden" name="hashtags_json" id="gr-hashtags-json" value="">
    <input type="hidden" name="menciones_json" id="gr-menciones-json" value="">
    <input type="hidden" name="media_json" id="gr-media-json" value="">
    <span id="gr-cuentas-hidden"></span>

    <div id="gr-composer-grid" style="display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:16px;align-items:start">

        <!-- ── IZQUIERDA: editor ─────────────────────────────────────────── -->
        <div class="gr-card" id="gr-composer-editor">
            <div class="flex flex-wrap items-center gap-2 pb-3 mb-1" style="border-bottom:1px dashed #e2e8f0">
                <input type="text" id="gr-ia-tema" placeholder="Tema (opcional para la IA)…" style="<?= $inp ?>;max-width:200px;flex:1">
                <button type="button" class="gr-iabtn" id="gr-ia-gen"><i data-lucide="sparkles" style="width:14px;height:14px"></i>Generar texto con IA</button>
                <button type="button" class="gr-iabtn" id="gr-ia-tags"><i data-lucide="hash" style="width:14px;height:14px"></i>Sugerir hashtags</button>
                <button type="button" class="gr-iabtn" id="gr-ia-idea"><i data-lucide="lightbulb" style="width:14px;height:14px"></i>Idea</button>
            </div>

            <label style="<?= $lbl ?>">Texto <span id="gr-texto-count" style="font-weight:400;color:#94a3b8"></span></label>
            <textarea name="texto" id="gr-texto" rows="6" style="<?= $inp ?>;resize:vertical"
                      placeholder="¿Qué quieres contar hoy?"><?= s((string) ($post['texto'] ?? '')) ?></textarea>

            <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px">
                <div><label style="<?= $lbl ?>">Enlace</label>
                    <input type="url" name="link" id="gr-link" value="<?= s((string) ($post['link'] ?? '')) ?>" placeholder="https://…" style="<?= $inp ?>"></div>
                <div><label style="<?= $lbl ?>">Ubicación</label>
                    <input type="text" name="ubicacion" id="gr-ubicacion" value="<?= s((string) ($post['ubicacion'] ?? '')) ?>" placeholder="Sevilla, España" style="<?= $inp ?>"></div>
            </div>

            <label style="<?= $lbl ?>">Tipo de contenido</label>
            <select name="tipo" id="gr-tipo" style="<?= $inp ?>;max-width:220px">
                <?php foreach (['imagen' => 'Imagen', 'carrusel' => 'Carrusel', 'video' => 'Vídeo', 'reel' => 'Reel', 'story' => 'Story', 'texto' => 'Solo texto'] as $tk => $tl): ?>
                    <option value="<?= $tk ?>"<?= ($post['tipo'] ?? 'imagen') === $tk ? ' selected' : '' ?>><?= $tl ?></option>
                <?php endforeach; ?>
            </select>

            <label style="<?= $lbl ?>">Hashtags <span style="font-weight:400;color:#94a3b8">(Enter añade)</span></label>
            <div id="gr-hashtags-list" class="flex flex-wrap gap-1 mb-1"></div>
            <input type="text" id="gr-hashtag-input" placeholder="#hashtag + Enter" style="<?= $inp ?>;max-width:240px">
            <div id="gr-sugeridos" class="flex flex-wrap gap-1 mt-1"></div>

            <label style="<?= $lbl ?>">Menciones</label>
            <div id="gr-menciones-list" class="flex flex-wrap gap-1 mb-1"></div>
            <input type="text" id="gr-mencion-input" placeholder="@cuenta + Enter" style="<?= $inp ?>;max-width:240px">

            <label style="<?= $lbl ?>">Media (varias imágenes = carrusel)</label>
            <div id="gr-media-list" class="flex flex-wrap gap-2 mb-2"></div>
            <div class="flex flex-wrap items-center gap-2">
                <input type="text" id="gr-media-url" placeholder="URL de imagen o vídeo…" style="<?= $inp ?>;flex:1;min-width:160px">
                <select id="gr-media-tipo" style="<?= $inp ?>;width:auto">
                    <option value="imagen">Imagen</option><option value="video">Vídeo</option>
                </select>
                <button type="button" id="gr-media-add" class="rounded-lg border px-3 py-2 text-sm" style="background:#f8fafc;color:#334155">Añadir</button>
                <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>" style="background:#f8fafc;color:#334155;cursor:pointer">
                    Subir fichero <input type="file" id="gr-media-file" accept="image/*,video/*" style="display:none">
                </label>
            </div>

            <label style="<?= $lbl ?>">Publicar en <span style="font-weight:400;color:#94a3b8">(elige una o varias cuentas)</span></label>
            <div class="flex flex-wrap gap-2" id="gr-composer-cuentas">
                <?php foreach ($cuentas as $c): ?>
                    <button type="button" class="gr-cuenta-chip" data-cuenta="<?= (int) $c['id'] ?>" data-plataforma="<?= s((string) $c['plataforma']) ?>"
                            style="display:inline-flex;align-items:center;gap:8px;border:2px solid #e2e8f0;border-radius:12px;background:#fff;padding:6px 10px;cursor:pointer">
                        <?= gr_avatar($c['avatar_url'] ?? null, (string) ($c['nombre_cuenta'] ?: $c['handle']), 26) ?>
                        <span style="text-align:left">
                            <span class="text-xs font-semibold" style="display:block;color:#1e293b"><?= s((string) ($c['handle'] ?: $c['nombre_cuenta'])) ?></span>
                            <?= gr_platform_chip((string) $c['plataforma']) ?>
                        </span>
                    </button>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- ── DERECHA: previews + validación + adaptación ───────────────── -->
        <div id="gr-composer-preview">
            <div id="gr-tabs" class="flex flex-wrap gap-1" style="margin-bottom:-1px;position:relative;z-index:1"></div>
            <div id="gr-panes" class="gr-card" style="border-top-left-radius:0;min-height:200px">
                <div id="gr-panes-empty" class="text-sm p-6 text-center" style="color:#94a3b8">
                    <i data-lucide="monitor-smartphone" style="width:28px;height:28px;margin:0 auto 6px;color:#cbd5e1"></i><br>
                    Selecciona cuentas a la izquierda para ver el preview por red,
                    la validación en vivo y el texto adaptado a cada plataforma.
                </div>
            </div>
        </div>
    </div>

    <!-- ── FOOTER ────────────────────────────────────────────────────────── -->
    <div class="gr-card mt-4 flex flex-wrap items-center gap-3" id="gr-composer-footer">
        <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>" style="color:#475569">Programar para
            <input type="datetime-local" name="scheduled_at" value="<?= s($schedValue) ?>" style="<?= $inp ?>;width:auto;display:inline-block;margin-left:6px">
        </label>
        <div class="ml-auto flex flex-wrap gap-2">
            <button type="submit" name="submit_mode" value="borrador" class="rounded-lg border px-4 py-2 text-sm font-semibold" style="background:#f8fafc;color:#334155">
                Guardar borrador</button>
            <button type="submit" name="submit_mode" value="aprobar" class="rounded-lg border px-4 py-2 text-sm font-semibold" style="background:#fef9c3;color:#854d0e;border-color:#fde68a">
                Enviar a aprobación</button>
            <button type="submit" name="submit_mode" value="programar" class="rounded-lg px-4 py-2 text-sm font-semibold text-white" style="background:var(--gr-secondary)">
                Programar</button>
            <button type="submit" name="submit_mode" value="publicar" class="rounded-lg px-4 py-2 text-sm font-semibold text-white" style="background:var(--gr-primary)">
                Publicar ahora</button>
        </div>
    </div>
</form>
</div>

<script data-fragment-script="gr-guide-steps-composer">
window.grGuideSteps = window.grGuideSteps || {};
window.grGuideSteps.composer = [
  { sel: null, title: 'Composer multi-red', text: 'Crea o edita una publicación con destino a varias plataformas a la vez: cada red recibe su propio texto adaptado, con su preview y su validación en vivo.' },
  { sel: '#gr-composer-editor', title: 'Editor', text: 'Redacta el texto (o genéralo con IA), añade enlace, ubicación, tipo de contenido, hashtags, menciones y media. «Sugerir hashtags» e «Idea» son atajos de IA sobre el texto que ya tengas escrito.' },
  { sel: '#gr-composer-cuentas', title: 'Elegir cuentas de destino', text: 'Selecciona una o varias cuentas conectadas. Solo se muestran las que tienen capacidad de publicar; cada una activa su preview correspondiente a la derecha.' },
  { sel: '#gr-composer-preview', title: 'Preview y validación por red', text: 'Una pestaña por cada cuenta seleccionada, con el preview de cómo se verá el post, avisos de validación (longitud, hashtags, medios requeridos…) y el texto adaptado a las normas de esa plataforma.' },
  { sel: '#gr-composer-footer', title: 'Guardar, aprobar, programar o publicar', text: '«Guardar borrador» no publica nada. «Enviar a aprobación» la deja pendiente de que el cliente la apruebe (si esa opción está activa en Ajustes). «Programar» usa la fecha/hora indicada arriba. «Publicar ahora» la envía de inmediato a todas las cuentas elegidas.' }
];
</script>
<?= gr_guide_engine_js() ?>
<?php gr_shell_close(); ?>
<script data-fragment-script>
(function () {
    if (!window.__grComposerInit) {
        window.__grComposerInit = true;

        var esc = function (s) {
            return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
                return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
            });
        };
        var $ = function (id) { return document.getElementById(id); };
        var S = null; // estado vivo del composer

        // ── Boot: se ejecuta en cada render/swap de la vista ────────────────
        window.grComposerBoot = function () {
            var cfgEl = $('gr-composer-cfg');
            if (!cfgEl) { return; }
            var cfg = JSON.parse(cfgEl.textContent);
            var p = cfg.post || {};
            S = window.__grComposerState = {
                cfg: cfg,
                texto: p.texto || '', link: p.link || '', ubicacion: p.ubicacion || '',
                tipo: p.tipo || 'imagen',
                hashtags: (p.hashtags || []).slice(),
                menciones: (p.menciones || []).slice(),
                media: (p.media || []).slice(),
                cuentas: (p.cuentas || []).slice(),
                adaptaciones: Object.assign({}, p.adaptaciones || {}),
                activeTab: null, timer: null
            };
            renderSugeridos(); renderHashtags(); renderMenciones(); renderMedia();
            syncCuentas(); renderTabs(); updateCounter(); scheduleValidate();
        };

        function plName(plat) { return (S.cfg.plats[plat] || {}).nombre || plat; }
        function selPlats() {
            var out = [];
            S.cuentas.forEach(function (cid) {
                var c = S.cfg.cuentas.find(function (x) { return x.id === cid; });
                if (c && out.indexOf(c.plataforma) === -1) { out.push(c.plataforma); }
            });
            return out;
        }
        function textoFor(plat) {
            var a = (S.adaptaciones[plat] || '').trim();
            return a !== '' ? a : S.texto;
        }

        // ── Renderizadores ──────────────────────────────────────────────────
        function renderSugeridos() {
            var box = $('gr-sugeridos');
            if (!box) { return; }
            var pend = (S.cfg.sugeridos || []).filter(function (t) {
                t = t.charAt(0) === '#' ? t : '#' + t;
                return S.hashtags.indexOf(t) === -1;
            });
            box.innerHTML = pend.length
                ? '<span style="font-size:11px;color:#94a3b8;align-self:center">Sugeridos:</span>' + pend.map(function (t) {
                    t = t.charAt(0) === '#' ? t : '#' + t;
                    return '<button type="button" class="gr-chip" data-gr-add-sug="' + esc(t) + '" style="background:#f1f5f9;color:#475569;cursor:pointer;border:0">+ ' + esc(t) + '</button>';
                }).join('') : '';
        }
        function renderHashtags() {
            var box = $('gr-hashtags-list');
            if (!box) { return; }
            box.innerHTML = S.hashtags.map(function (t, i) {
                return '<span class="gr-chip">' + esc(t) + '<button type="button" data-gr-remove-tag="' + i + '">×</button></span>';
            }).join('') || '<span style="font-size:12px;color:#cbd5e1">sin hashtags</span>';
            renderSugeridos();
        }
        function renderMenciones() {
            var box = $('gr-menciones-list');
            if (!box) { return; }
            box.innerHTML = S.menciones.map(function (t, i) {
                return '<span class="gr-chip" style="background:#ecfeff;color:#0e7490">' + esc(t) + '<button type="button" data-gr-remove-mencion="' + i + '">×</button></span>';
            }).join('') || '<span style="font-size:12px;color:#cbd5e1">sin menciones</span>';
        }
        function renderMedia() {
            var box = $('gr-media-list');
            if (!box) { return; }
            box.innerHTML = S.media.map(function (m, i) {
                var inner = m.tipo === 'video'
                    ? '<span style="width:64px;height:64px;border-radius:10px;background:#1e293b;display:inline-flex;align-items:center;justify-content:center;color:#fff">▶</span>'
                    : '<img src="' + esc(m.url) + '" style="width:64px;height:64px;border-radius:10px;object-fit:cover" alt="">';
                return '<span style="position:relative;display:inline-block">' + inner +
                    '<button type="button" data-gr-remove-media="' + i + '" title="Quitar" ' +
                    'style="position:absolute;top:-6px;right:-6px;width:18px;height:18px;border-radius:9999px;border:0;background:#ef4444;color:#fff;font-size:11px;line-height:1;cursor:pointer">×</button></span>';
            }).join('');
            // sugerencia de tipo coherente con la media
            var sel = $('gr-tipo');
            if (sel) {
                var imgs = S.media.filter(function (m) { return m.tipo !== 'video'; }).length;
                if (S.media.some(function (m) { return m.tipo === 'video'; }) && sel.value === 'imagen') { sel.value = S.tipo = 'video'; }
                else if (imgs > 1 && sel.value === 'imagen') { sel.value = S.tipo = 'carrusel'; }
            }
        }
        function syncCuentas() {
            var box = $('gr-cuentas-hidden');
            if (!box) { return; }
            box.innerHTML = S.cuentas.map(function (cid) {
                return '<input type="hidden" name="cuentas[]" value="' + cid + '">';
            }).join('');
            document.querySelectorAll('#gr-composer .gr-cuenta-chip').forEach(function (b) {
                var on = S.cuentas.indexOf(parseInt(b.dataset.cuenta, 10)) !== -1;
                b.style.borderColor = on ? 'var(--gr-primary)' : '#e2e8f0';
                b.style.background = on ? '#eef2ff' : '#fff';
            });
        }
        function renderTabs() {
            var tabs = $('gr-tabs'), panes = $('gr-panes');
            if (!tabs || !panes) { return; }
            var plats = selPlats();
            if (plats.indexOf(S.activeTab) === -1) { S.activeTab = plats[0] || null; }
            tabs.innerHTML = plats.map(function (pl) {
                var c = S.cfg.plats[pl] || {};
                return '<button type="button" class="gr-tab-btn" data-gr-tab="' + esc(pl) + '" aria-selected="' + (pl === S.activeTab) + '">' +
                    '<span style="width:9px;height:9px;border-radius:9999px;background:' + esc(c.color || '#64748b') + ';display:inline-block"></span>' +
                    esc(c.nombre || pl) + '</button>';
            }).join('');
            var empty = $('gr-panes-empty');
            if (empty) { empty.style.display = plats.length ? 'none' : ''; }
            // crear panes que falten, quitar los sobrantes (las adaptaciones editadas se conservan)
            panes.querySelectorAll('.gr-pane').forEach(function (pane) {
                if (plats.indexOf(pane.dataset.plataforma) === -1) { pane.remove(); }
            });
            plats.forEach(function (pl) {
                if (!panes.querySelector('.gr-pane[data-plataforma="' + pl + '"]')) {
                    var c = S.cfg.plats[pl] || {};
                    var pane = document.createElement('div');
                    pane.className = 'gr-pane';
                    pane.dataset.plataforma = pl;
                    pane.innerHTML =
                        '<div class="gr-prev-body"></div>' +
                        '<div style="font-size:11px;color:#94a3b8;margin:8px 0 10px">' + esc(c.recomendaciones || '') + '</div>' +
                        '<div class="gr-valid" data-plataforma="' + esc(pl) + '" style="font-size:13px"></div>' +
                        '<div style="display:flex;align-items:center;gap:8px;margin:12px 0 4px">' +
                        '<span style="font-size:12px;font-weight:600;color:#64748b">Texto adaptado para ' + esc(c.nombre || pl) + '</span>' +
                        '<button type="button" class="gr-adapt-btn gr-iabtn" data-plataforma="' + esc(pl) + '" style="padding:3px 10px;font-size:12px">' +
                        'Adaptar automáticamente</button></div>' +
                        '<textarea class="gr-adapt-text" name="adaptaciones[' + esc(pl) + ']" data-plataforma="' + esc(pl) + '" rows="3" ' +
                        'placeholder="Vacío = se usa el texto general" ' +
                        'style="width:100%;border:1px solid #e2e8f0;border-radius:10px;padding:8px 10px;font-size:13px;color:#1e293b"></textarea>';
                    panes.appendChild(pane);
                    var ta = pane.querySelector('.gr-adapt-text');
                    if (S.adaptaciones[pl]) { ta.value = S.adaptaciones[pl]; }
                }
            });
            panes.querySelectorAll('.gr-pane').forEach(function (pane) {
                pane.style.display = pane.dataset.plataforma === S.activeTab ? '' : 'none';
                renderPreview(pane.dataset.plataforma);
            });
        }
        function renderPreview(plat) {
            var pane = document.querySelector('#gr-panes .gr-pane[data-plataforma="' + plat + '"]');
            if (!pane) { return; }
            var body = pane.querySelector('.gr-prev-body');
            var c = S.cfg.plats[plat] || {};
            var cta = S.cfg.cuentas.find(function (x) { return x.plataforma === plat && S.cuentas.indexOf(x.id) !== -1; }) || {};
            var vertical = ['video', 'reel', 'story'].indexOf(S.tipo) !== -1;
            var ratio = vertical ? (c.ratio_video || '9 / 16') : (c.ratio_imagen || '1 / 1');
            var m = S.media[0];
            var mediaHtml = '';
            if (m) {
                mediaHtml = m.tipo === 'video'
                    ? '<div style="width:100%;aspect-ratio:' + ratio + ';background:#0f172a;display:flex;align-items:center;justify-content:center;color:#fff;font-size:34px">▶</div>'
                    : '<div style="position:relative"><img src="' + esc(m.url) + '" alt="" style="width:100%;aspect-ratio:' + ratio + ';object-fit:cover;display:block">' +
                      (S.media.length > 1 ? '<span style="position:absolute;top:8px;right:8px;background:rgba(15,23,42,.75);color:#fff;border-radius:9999px;font-size:11px;padding:2px 8px">1/' + S.media.length + '</span>' : '') + '</div>';
            } else if (S.tipo !== 'texto') {
                mediaHtml = '<div style="width:100%;aspect-ratio:' + ratio + ';background:repeating-linear-gradient(45deg,#f8fafc,#f8fafc 12px,#f1f5f9 12px,#f1f5f9 24px);display:flex;align-items:center;justify-content:center;color:#94a3b8;font-size:12px">sin media (' + esc(ratio.replace(' / ', ':')) + ')</div>';
            }
            var txt = textoFor(plat);
            var max = c.max_texto || 0;
            var over = max > 0 && txt.length > max;
            var shown = over ? txt.slice(0, max) : txt;
            var avatar = cta.avatar
                ? '<img src="' + esc(cta.avatar) + '" style="width:30px;height:30px;border-radius:9999px;object-fit:cover" alt="">'
                : '<span style="width:30px;height:30px;border-radius:9999px;background:' + esc(c.color || '#64748b') + ';display:inline-flex;align-items:center;justify-content:center;color:#fff;font-size:13px;font-weight:700">' + esc((cta.nombre || plat).charAt(0).toUpperCase()) + '</span>';
            body.innerHTML =
                '<div style="border:1px solid #e2e8f0;border-radius:14px;overflow:hidden;max-width:340px;margin:0 auto;background:#fff;box-shadow:0 2px 8px rgba(15,23,42,.05)">' +
                '<div style="display:flex;align-items:center;gap:8px;padding:8px 10px">' + avatar +
                '<div style="min-width:0"><div style="font-size:12px;font-weight:700;color:#1e293b">' + esc(cta.nombre || plName(plat)) + '</div>' +
                '<div style="font-size:11px;color:#94a3b8">' + esc(cta.handle || '') + (S.ubicacion ? ' · ' + esc(S.ubicacion) : '') + '</div></div>' +
                '<span style="margin-left:auto;font-size:10px;color:' + esc(c.color || '#64748b') + ';font-weight:700;text-transform:uppercase">' + esc(plName(plat)) + '</span></div>' +
                mediaHtml +
                '<div style="padding:10px;font-size:12.5px;color:#1e293b;white-space:pre-wrap;word-break:break-word">' + esc(shown) +
                (over ? '<span style="color:#ef4444">▮ recortado a ' + max + '</span>' : '') +
                (S.hashtags.length ? '<div style="color:' + esc(c.color || '#4338ca') + ';margin-top:4px">' + esc(S.hashtags.join(' ')) + '</div>' : '') +
                (S.link ? '<div style="color:#0ea5e9;margin-top:4px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">' + esc(S.link) + '</div>' : '') +
                '</div></div>';
        }

        // ── Validación en vivo (debounce 500 ms) ────────────────────────────
        function scheduleValidate() {
            if (!S) { return; }
            clearTimeout(S.timer);
            S.timer = setTimeout(validateAll, 500);
        }
        function validateAll() {
            selPlats().forEach(function (pl) {
                window.grPost(S.cfg.urls.validate, {
                    plataforma: pl, texto: textoFor(pl),
                    hashtags: JSON.stringify(S.hashtags), media: JSON.stringify(S.media), tipo: S.tipo, link: S.link
                }).then(function (r) {
                    var box = document.querySelector('#gr-panes .gr-valid[data-plataforma="' + pl + '"]');
                    if (!box) { return; }
                    var h = '';
                    (r.errors || []).forEach(function (e) { h += '<div style="color:#b91c1c;display:flex;gap:6px"><span>⛔</span><span>' + esc(e) + '</span></div>'; });
                    (r.warnings || []).forEach(function (w) { h += '<div style="color:#b45309;display:flex;gap:6px"><span>⚠️</span><span>' + esc(w) + '</span></div>'; });
                    box.innerHTML = h || '<div style="color:#166534">✓ Sin problemas para ' + esc(plName(pl)) + '</div>';
                });
            });
        }
        function updateCounter() {
            var el = $('gr-texto-count');
            if (!el || !S) { return; }
            var lens = selPlats().map(function (pl) { return S.cfg.plats[pl] && S.cfg.plats[pl].max_texto; }).filter(Boolean);
            var min = lens.length ? Math.min.apply(null, lens) : 0;
            el.textContent = '· ' + S.texto.length + (min ? ' / ' + min + ' (límite más estricto)' : '') + ' caracteres';
            el.style.color = min && S.texto.length > min ? '#ef4444' : '#94a3b8';
        }
        function addTag(kind, val, prefix) {
            val = (val || '').trim();
            if (!val) { return; }
            if (val.charAt(0) !== prefix) { val = prefix + val.replace(/\s+/g, ''); }
            var arr = kind === '#' ? S.hashtags : S.menciones;
            if (arr.indexOf(val) === -1) { arr.push(val); }
            if (kind === '#') { renderHashtags(); } else { renderMenciones(); }
            refreshAll();
        }
        function refreshAll() {
            selPlats().forEach(renderPreview);
            updateCounter();
            scheduleValidate();
        }

        // ── Delegación de eventos (una sola vez; HTMX reemplaza el DOM) ─────
        document.addEventListener('input', function (ev) {
            if (!ev.target.closest('#gr-composer') || !S) { return; }
            var t = ev.target;
            if (t.id === 'gr-texto') { S.texto = t.value; refreshAll(); }
            else if (t.id === 'gr-link') { S.link = t.value; refreshAll(); }
            else if (t.id === 'gr-ubicacion') { S.ubicacion = t.value; selPlats().forEach(renderPreview); }
            else if (t.classList.contains('gr-adapt-text')) {
                S.adaptaciones[t.dataset.plataforma] = t.value;
                renderPreview(t.dataset.plataforma);
                scheduleValidate();
            }
        });

        document.addEventListener('change', function (ev) {
            if (!ev.target.closest('#gr-composer') || !S) { return; }
            var t = ev.target;
            if (t.id === 'gr-tipo') { S.tipo = t.value; refreshAll(); }
            else if (t.id === 'gr-media-file' && t.files && t.files[0]) {
                var fd = new FormData();
                fd.append('file', t.files[0]);
                window.grPost(S.cfg.urls.upload, fd).then(function (r) {
                    if (r.ok) { S.media.push({ url: r.url, tipo: r.tipo }); renderMedia(); refreshAll(); }
                    else { window.grToast(r.error || 'No se pudo subir', false); }
                    t.value = '';
                });
            }
        });

        document.addEventListener('keydown', function (ev) {
            if (ev.key !== 'Enter' || !S) { return; }
            var t = ev.target;
            if (t.id === 'gr-hashtag-input') { ev.preventDefault(); addTag('#', t.value, '#'); t.value = ''; }
            else if (t.id === 'gr-mencion-input') { ev.preventDefault(); addTag('@', t.value, '@'); t.value = ''; }
            else if (t.id === 'gr-media-url') { ev.preventDefault(); var b = $('gr-media-add'); if (b) { b.click(); } }
        });

        document.addEventListener('click', function (ev) {
            var root = ev.target.closest('#gr-composer');
            if (!root || !S) { return; }
            var t;
            if ((t = ev.target.closest('[data-gr-add-sug]'))) { addTag('#', t.dataset.grAddSug, '#'); return; }
            if ((t = ev.target.closest('[data-gr-remove-tag]'))) { S.hashtags.splice(+t.dataset.grRemoveTag, 1); renderHashtags(); refreshAll(); return; }
            if ((t = ev.target.closest('[data-gr-remove-mencion]'))) { S.menciones.splice(+t.dataset.grRemoveMencion, 1); renderMenciones(); return; }
            if ((t = ev.target.closest('[data-gr-remove-media]'))) { S.media.splice(+t.dataset.grRemoveMedia, 1); renderMedia(); refreshAll(); return; }
            if (ev.target.closest('#gr-media-add')) {
                var url = $('gr-media-url').value.trim();
                if (!url) { return; }
                window.grPost(S.cfg.urls.upload, { url: url, tipo: $('gr-media-tipo').value }).then(function (r) {
                    if (r.ok) { S.media.push({ url: r.url, tipo: r.tipo }); $('gr-media-url').value = ''; renderMedia(); refreshAll(); }
                    else { window.grToast(r.error || 'URL no válida', false); }
                });
                return;
            }
            if ((t = ev.target.closest('.gr-cuenta-chip'))) {
                var id = parseInt(t.dataset.cuenta, 10);
                var i = S.cuentas.indexOf(id);
                if (i === -1) { S.cuentas.push(id); S.activeTab = t.dataset.plataforma; }
                else { S.cuentas.splice(i, 1); }
                syncCuentas(); renderTabs(); updateCounter(); scheduleValidate();
                return;
            }
            if ((t = ev.target.closest('.gr-tab-btn'))) { S.activeTab = t.dataset.grTab; renderTabs(); return; }
            if ((t = ev.target.closest('.gr-adapt-btn'))) {
                var pl = t.dataset.plataforma;
                window.grPost(S.cfg.urls.adapt, { plataforma: pl, texto: S.texto, hashtags: JSON.stringify(S.hashtags) })
                    .then(function (r) {
                        if (!r.ok) { window.grToast(r.error || 'Error al adaptar', false); return; }
                        S.adaptaciones[pl] = r.texto;
                        var ta = document.querySelector('#gr-panes .gr-adapt-text[data-plataforma="' + pl + '"]');
                        if (ta) { ta.value = r.texto; }
                        renderPreview(pl); scheduleValidate();
                        window.grToast((r.ajustes && r.ajustes.length) ? r.ajustes.join(' ') : 'Texto adaptado a ' + plName(pl));
                    });
                return;
            }
            if (ev.target.closest('#gr-ia-gen') || ev.target.closest('#gr-ia-idea')) {
                var tipoGen = ev.target.closest('#gr-ia-idea') ? 'idea' : 'texto';
                window.grPost(S.cfg.urls.generate, { tipo: tipoGen, tema: $('gr-ia-tema').value })
                    .then(function (r) {
                        if (!r.ok) { window.grToast(r.error || 'Error IA', false); return; }
                        var ta = $('gr-texto');
                        S.texto = r.texto || '';
                        if (ta) { ta.value = S.texto; }
                        if (r.hashtags && r.hashtags.length && !S.hashtags.length) { S.hashtags = r.hashtags.slice(); renderHashtags(); }
                        refreshAll();
                        window.grToast(tipoGen === 'idea' ? 'Idea generada según el tono de la marca' : 'Texto generado según el tono de la marca');
                    });
                return;
            }
            if (ev.target.closest('#gr-ia-tags')) {
                window.grPost(S.cfg.urls.generate, { tipo: 'hashtags', tema: $('gr-ia-tema').value })
                    .then(function (r) {
                        if (!r.ok) { window.grToast(r.error || 'Error IA', false); return; }
                        (r.hashtags || []).forEach(function (h) { if (S.hashtags.indexOf(h) === -1) { S.hashtags.push(h); } });
                        renderHashtags(); refreshAll();
                    });
                return;
            }
        });

        // Serializar el estado en los hidden ANTES de que htmx serialice el form.
        // En FASE DE CAPTURA: htmx engancha su handler en el propio <form>, que
        // se dispara antes que un listener de burbujeo en document — si esto se
        // registrara en burbujeo, se enviarían los hidden vacíos.
        var grSerializar = function (ev) {
            var f = ev.target && ev.target.closest && ev.target.closest('#gr-composer-form');
            if (!f || !S) { return; }
            $('gr-hashtags-json').value = JSON.stringify(S.hashtags);
            $('gr-menciones-json').value = JSON.stringify(S.menciones);
            $('gr-media-json').value = JSON.stringify(S.media);
        };
        document.addEventListener('submit', grSerializar, true);
        // Red de seguridad: htmx recalcula los parámetros justo antes de enviar.
        document.addEventListener('htmx:configRequest', function (ev) {
            var f = ev.target && ev.target.closest && ev.target.closest('#gr-composer-form');
            if (!f || !S || !ev.detail || !ev.detail.parameters) { return; }
            ev.detail.parameters['hashtags_json'] = JSON.stringify(S.hashtags);
            ev.detail.parameters['menciones_json'] = JSON.stringify(S.menciones);
            ev.detail.parameters['media_json'] = JSON.stringify(S.media);
        });
    }
    if (window.grComposerBoot) { window.grComposerBoot(); }
})();
</script>
