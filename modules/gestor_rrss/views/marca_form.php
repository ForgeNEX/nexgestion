<?php
/**
 * gestor_rrss · rrss_marca_form — Alta/edición de marca con TODOS los campos
 * de branding (gr_marcas), mini-modal de alta rápida de cliente, chips de
 * hashtags/keywords y PREVIEW EN VIVO de la identidad.
 * Form clásico POST → marca_save (el router re-renderiza con flash).
 *
 * @var PDO $pdo
 */
require_once __DIR__ . '/../includes/ui.php';

gr_shell_open($pdo, ['active' => 'rrss_marca_form', 'title' => 'Marca']);

$id = (int) ($_GET['id'] ?? 0);
$flash = $GLOBALS['module_action_result'] ?? null;
if ($id <= 0 && is_array($flash) && !empty($flash['ok']) && !empty($flash['id'])) {
    $id = (int) $flash['id']; // tras alta con éxito, re-render en modo edición
}

$marca = null;
if ($id > 0) {
    if (gr_brand_allowed($pdo, $id)) {
        $st = $pdo->prepare('SELECT m.*, c.name AS cliente_nombre FROM gr_marcas m
                             LEFT JOIN clients c ON c.id = m.client_id WHERE m.id = ?');
        $st->execute([$id]);
        $marca = $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }
    if (!$marca) {
        echo '<div class="rounded-xl px-4 py-3 mb-4 text-sm" style="background:#fee2e2;color:#b91c1c">Marca no encontrada o sin acceso.</div>';
        echo '<a href="router.php?view=rrss_panel" class="text-sm underline" style="color:#4f46e5" hx-get="router.php?view=rrss_panel" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true">Volver a clientes y marcas</a>';
        gr_shell_close();
        return;
    }
}

$clientes = [];
try { $clientes = $pdo->query('SELECT id, name FROM clients ORDER BY name')->fetchAll(PDO::FETCH_ASSOC); }
catch (Throwable $e) { /* sin clientes */ }

$v = static fn(string $k, $def = '') => s((string) ($marca[$k] ?? $def));
$hashtags = gr_json_dec($marca['hashtags_json'] ?? '[]');
$keywords = gr_json_dec($marca['keywords_json'] ?? '[]');
$tonos = ['cercano' => 'Cercano', 'formal' => 'Formal', 'ventas' => 'Orientado a ventas',
          'divertido' => 'Divertido', 'inspirador' => 'Inspirador', 'tecnico' => 'Técnico'];
$cPri = (string) ($marca['color_primario'] ?? '#4f46e5');
$cSec = (string) ($marca['color_secundario'] ?? '#0ea5e9');
$formAction = 'router.php?view=rrss_marca_form&action=marca_save' . ($id > 0 ? '&id=' . $id : '');

$lbl = static fn(string $t) => '<label class="block text-xs font-medium mb-1" style="color:#475569">' . s($t) . '</label>';
$inp = 'w-full rounded-lg border text-sm py-1.5 px-3';

$chipsField = static function (string $name, array $items, string $placeholder) use ($lbl): void {
    echo '<div>';
    echo $lbl($name === 'hashtags_json' ? 'Hashtags de marca' : 'Keywords SEO');
    echo '<div class="rounded-lg border px-2 py-1.5 flex flex-wrap items-center gap-1" data-gr-chips="' . s($name) . '" style="min-height:38px;background:#fff">';
    foreach ($items as $it) {
        echo '<span class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs" data-gr-chip style="background:#eef2ff;color:#4338ca">'
           . s((string) $it)
           . '<button type="button" data-gr-chip-del class="font-bold" style="color:#818cf8;line-height:1" aria-label="Quitar">&times;</button></span>';
    }
    echo '<input type="text" data-gr-chip-input placeholder="' . s($placeholder) . '" class="text-sm" style="border:0;outline:none;flex:1;min-width:130px;background:transparent">';
    echo '<input type="hidden" name="' . s($name) . '" value="' . s(gr_json_enc(array_values($items))) . '">';
    echo '</div>';
    echo '<p class="text-xs mt-1" style="color:#94a3b8">Escribe y pulsa Enter para añadir.</p>';
    echo '</div>';
};
?>

<div class="flex items-center gap-2 mb-4">
    <a href="router.php?view=rrss_panel" class="inline-flex items-center gap-1 text-sm" style="color:#64748b" hx-get="router.php?view=rrss_panel" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true">
        <i data-lucide="arrow-left" style="width:15px;height:15px"></i>Clientes y marcas
    </a>
    <h2 class="text-lg font-semibold ml-2" style="color:#1e293b"><?= $marca ? 'Editar marca' : 'Nueva marca' ?></h2>
    <?php if ($marca): ?><span class="text-sm" style="color:#94a3b8">· <?= s($marca['nombre']) ?></span><?php endif; ?>
</div>

<div style="display:grid;grid-template-columns:minmax(0,2fr) minmax(280px,1fr);gap:16px" id="gr-mf-grid">
<form method="post" action="<?= s($formAction) ?>" id="gr-mf" class="rounded-2xl border bg-white p-5" style="min-width:0"
      hx-post="<?= s($formAction) ?>" hx-target="#main-content" hx-swap="innerHTML">
    <?php if ($id > 0): ?><input type="hidden" name="id" value="<?= $id ?>"><?php endif; ?>

    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px">
        <div>
            <?= $lbl('Nombre de la marca *') ?>
            <input type="text" name="nombre" required value="<?= $v('nombre') ?>" class="<?= $inp ?>" placeholder="La Taberna del Sur">
        </div>
        <div>
            <?= $lbl('Cliente (CRM) *') ?>
            <div class="flex items-center gap-1.5">
                <select name="client_id" required class="<?= $inp ?>" id="gr-mf-cliente">
                    <option value="">— Selecciona cliente —</option>
                    <?php foreach ($clientes as $c): ?>
                        <option value="<?= (int) $c['id'] ?>"<?= (int) ($marca['client_id'] ?? 0) === (int) $c['id'] ? ' selected' : '' ?>><?= s($c['name']) ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="button" id="gr-qc-open" class="rounded-lg border px-2 py-1.5" title="Crear cliente nuevo" style="color:#4f46e5;flex:none">
                    <i data-lucide="user-plus" style="width:16px;height:16px"></i>
                </button>
            </div>
        </div>
        <div>
            <?= $lbl('Sector') ?>
            <input type="text" name="sector" value="<?= $v('sector') ?>" class="<?= $inp ?>" placeholder="Hostelería, salud, moda…">
        </div>
        <div>
            <?= $lbl('Estado') ?>
            <select name="estado" class="<?= $inp ?>">
                <option value="activa"<?= ($marca['estado'] ?? 'activa') === 'activa' ? ' selected' : '' ?>>Activa</option>
                <option value="pausada"<?= ($marca['estado'] ?? '') === 'pausada' ? ' selected' : '' ?>>Pausada</option>
            </select>
        </div>
    </div>

    <div class="mt-4" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px">
        <div>
            <?= $lbl('Logo (URL)') ?>
            <input type="url" name="logo_url" value="<?= $v('logo_url') ?>" class="<?= $inp ?>" placeholder="https://… o data:image/…" data-gr-prev="logo">
        </div>
        <div>
            <?= $lbl('Icono / favicon (URL)') ?>
            <input type="url" name="icono_url" value="<?= $v('icono_url') ?>" class="<?= $inp ?>" placeholder="https://…" data-gr-prev="icono">
        </div>
        <div>
            <?= $lbl('Color primario') ?>
            <div class="flex items-center gap-2">
                <input type="color" name="color_primario" value="<?= s($cPri) ?>" data-gr-prev="c1" style="width:42px;height:34px;border:1px solid #e2e8f0;border-radius:8px;padding:2px;background:#fff">
                <span class="text-xs" style="color:#64748b" data-gr-c1-label><?= s($cPri) ?></span>
            </div>
        </div>
        <div>
            <?= $lbl('Color secundario') ?>
            <div class="flex items-center gap-2">
                <input type="color" name="color_secundario" value="<?= s($cSec) ?>" data-gr-prev="c2" style="width:42px;height:34px;border:1px solid #e2e8f0;border-radius:8px;padding:2px;background:#fff">
                <span class="text-xs" style="color:#64748b" data-gr-c2-label><?= s($cSec) ?></span>
            </div>
        </div>
    </div>

    <div class="mt-4">
        <?= $lbl('Descripción de la marca') ?>
        <textarea name="descripcion" rows="2" class="<?= $inp ?>" placeholder="Qué es, qué la hace especial…"><?= $v('descripcion') ?></textarea>
    </div>

    <div class="mt-4" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px">
        <div>
            <?= $lbl('Tono de comunicación') ?>
            <select name="tono" class="<?= $inp ?>">
                <?php foreach ($tonos as $tk => $tl): ?>
                    <option value="<?= s($tk) ?>"<?= ($marca['tono'] ?? 'cercano') === $tk ? ' selected' : '' ?>><?= s($tl) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <?= $lbl('Idioma principal') ?>
            <select name="idioma" class="<?= $inp ?>">
                <?php foreach (['es' => 'Español', 'en' => 'Inglés', 'pt' => 'Portugués', 'fr' => 'Francés', 'de' => 'Alemán'] as $ik => $il): ?>
                    <option value="<?= s($ik) ?>"<?= ($marca['idioma'] ?? 'es') === $ik ? ' selected' : '' ?>><?= s($il) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <?= $lbl('Web') ?>
            <input type="url" name="web" value="<?= $v('web') ?>" class="<?= $inp ?>" placeholder="https://mimarca.com">
        </div>
        <div>
            <?= $lbl('Contacto') ?>
            <input type="text" name="contacto" value="<?= $v('contacto') ?>" class="<?= $inp ?>" placeholder="email · teléfono">
        </div>
        <div>
            <?= $lbl('Audiencia objetivo') ?>
            <input type="text" name="audiencia" value="<?= $v('audiencia') ?>" class="<?= $inp ?>" placeholder="Familias 30-60, turismo…">
        </div>
        <div>
            <?= $lbl('Zona geográfica') ?>
            <input type="text" name="zona" value="<?= $v('zona') ?>" class="<?= $inp ?>" placeholder="Sevilla centro">
        </div>
    </div>

    <div class="mt-4" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:12px">
        <?php $chipsField('hashtags_json', $hashtags, '#hashtag + Enter'); ?>
        <?php $chipsField('keywords_json', $keywords, 'keyword + Enter'); ?>
    </div>

    <div class="mt-4">
        <?= $lbl('Notas internas') ?>
        <textarea name="notas" rows="2" class="<?= $inp ?>" placeholder="Acuerdos con el cliente, restricciones de contenido…"><?= $v('notas') ?></textarea>
    </div>

    <div class="mt-5 flex flex-wrap items-center gap-2" style="border-top:1px solid #e2e8f0;padding-top:16px">
        <button type="submit" class="inline-flex items-center gap-1.5 rounded-lg px-4 py-2 text-sm text-white" style="background:var(--gr-primary)">
            <i data-lucide="save" style="width:15px;height:15px"></i><?= $marca ? 'Guardar cambios' : 'Crear marca' ?>
        </button>
        <a href="router.php?view=rrss_panel" class="rounded-lg border px-4 py-2 text-sm" style="color:#475569" hx-get="router.php?view=rrss_panel" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true">Cancelar</a>
        <?php if ($marca): ?>
            <button type="button"
                    data-gr-action="router.php?view=rrss_marca_form&action=marca_delete"
                    data-gr-params='{"id":<?= $id ?>}'
                    data-gr-confirm="Se eliminará la marca «<?= s($marca['nombre']) ?>» con TODAS sus cuentas, publicaciones, interacciones y métricas. Esta acción no se puede deshacer."
                    data-gr-redirect="router.php?view=rrss_panel"
                    class="ml-auto inline-flex items-center gap-1.5 rounded-lg px-3 py-2 text-sm" style="background:#fee2e2;color:#b91c1c">
                <i data-lucide="trash-2" style="width:15px;height:15px"></i>Eliminar marca
            </button>
        <?php endif; ?>
    </div>
</form>

<!-- Panel lateral: preview en vivo de la identidad -->
<div style="min-width:0">
    <div class="rounded-2xl border bg-white overflow-hidden" style="position:sticky;top:12px">
        <div class="px-4 py-2.5 text-xs font-semibold" style="background:#f8fafc;border-bottom:1px solid #e2e8f0;color:#475569">
            <i data-lucide="eye" style="width:13px;height:13px;display:inline-block;vertical-align:-2px"></i> Vista previa de la identidad
        </div>
        <div id="gr-mf-prev-head" style="background:linear-gradient(100deg,<?= s($cPri) ?>,<?= s($cSec) ?>);padding:22px 18px;color:#fff">
            <div class="flex items-center gap-3">
                <img id="gr-mf-prev-logo" src="<?= $v('logo_url') ?>" alt=""
                     style="width:52px;height:52px;border-radius:9999px;object-fit:cover;background:rgba(255,255,255,.25);<?= empty($marca['logo_url']) ? 'display:none' : '' ?>">
                <span id="gr-mf-prev-ini" style="width:52px;height:52px;border-radius:9999px;background:rgba(255,255,255,.25);display:<?= empty($marca['logo_url']) ? 'inline-flex' : 'none' ?>;align-items:center;justify-content:center;font-weight:700;font-size:22px"><?= s(mb_substr(trim((string) ($marca['nombre'] ?? '')) !== '' ? (string) $marca['nombre'] : '?', 0, 1)) ?></span>
                <div style="min-width:0">
                    <div class="text-xs" style="opacity:.85" id="gr-mf-prev-cliente"><?= s($marca['cliente_nombre'] ?? 'Cliente') ?></div>
                    <div class="text-lg font-semibold leading-tight" id="gr-mf-prev-nombre"><?= $marca ? s($marca['nombre']) : 'Nombre de la marca' ?></div>
                    <div class="text-xs" style="opacity:.85" id="gr-mf-prev-sector"><?= $v('sector') ?: 'Sector' ?></div>
                </div>
            </div>
        </div>
        <div class="p-4 text-xs" style="color:#64748b">
            <div class="flex items-center gap-2 mb-2">
                <span style="width:14px;height:14px;border-radius:4px;background:<?= s($cPri) ?>" id="gr-mf-prev-sw1"></span>
                <span style="width:14px;height:14px;border-radius:4px;background:<?= s($cSec) ?>" id="gr-mf-prev-sw2"></span>
                <span>Paleta de la marca</span>
                <img id="gr-mf-prev-icono" src="<?= $v('icono_url') ?>" alt="" style="width:18px;height:18px;border-radius:4px;object-fit:cover;margin-left:auto;<?= empty($marca['icono_url']) ? 'display:none' : '' ?>" title="Icono">
            </div>
            La cabecera de todas las secciones de esta marca usará este degradado y logo. Se actualiza en vivo al cambiar los campos.
        </div>
    </div>
</div>
</div>

<!-- Mini-modal: alta rápida de cliente -->
<div id="gr-qc-modal" style="display:none;position:fixed;inset:0;z-index:60;background:rgba(15,23,42,.45);align-items:center;justify-content:center;padding:16px">
    <div class="rounded-2xl bg-white shadow-xl p-5" style="width:100%;max-width:380px">
        <div class="flex items-center gap-2 mb-3">
            <i data-lucide="user-plus" style="width:18px;height:18px;color:#4f46e5"></i>
            <h3 class="font-semibold text-sm" style="color:#1e293b">Nuevo cliente</h3>
            <button type="button" id="gr-qc-close" class="ml-auto" style="color:#94a3b8" aria-label="Cerrar"><i data-lucide="x" style="width:16px;height:16px"></i></button>
        </div>
        <div class="mb-2"><?= $lbl('Nombre *') ?><input type="text" id="gr-qc-name" class="<?= $inp ?>" placeholder="Nombre o razón social"></div>
        <div class="mb-2"><?= $lbl('Email') ?><input type="email" id="gr-qc-email" class="<?= $inp ?>" placeholder="opcional"></div>
        <div class="mb-3"><?= $lbl('Teléfono') ?><input type="text" id="gr-qc-phone" class="<?= $inp ?>" placeholder="opcional"></div>
        <div class="flex justify-end gap-2">
            <button type="button" id="gr-qc-cancel" class="rounded-lg border px-3 py-1.5 text-sm" style="color:#475569">Cancelar</button>
            <button type="button" id="gr-qc-save" class="rounded-lg px-3 py-1.5 text-sm text-white" style="background:#4f46e5">Crear cliente</button>
        </div>
    </div>
</div>

<script data-fragment-script>
(function () {
    if (window.__grMarcaFormInit) { if (window.grIcons) grIcons(); return; }
    window.__grMarcaFormInit = true;

    // ── Chips (hashtags / keywords): delegación en document ──
    function grMfChipsSync(box) {
        var hidden = box.querySelector('input[type="hidden"]');
        var vals = [];
        box.querySelectorAll('[data-gr-chip]').forEach(function (ch) {
            vals.push(ch.childNodes[0].textContent.trim());
        });
        if (hidden) hidden.value = JSON.stringify(vals);
    }
    document.addEventListener('keydown', function (ev) {
        var input = ev.target.closest('[data-gr-chip-input]');
        if (!input || ev.key !== 'Enter') return;
        ev.preventDefault();
        var val = input.value.trim();
        if (!val) return;
        var box = input.closest('[data-gr-chips]');
        if (box.getAttribute('data-gr-chips') === 'hashtags_json' && val[0] !== '#') val = '#' + val;
        var chip = document.createElement('span');
        chip.className = 'inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs';
        chip.setAttribute('data-gr-chip', '');
        chip.style.cssText = 'background:#eef2ff;color:#4338ca';
        chip.appendChild(document.createTextNode(val));
        var del = document.createElement('button');
        del.type = 'button'; del.setAttribute('data-gr-chip-del', '');
        del.className = 'font-bold'; del.style.cssText = 'color:#818cf8;line-height:1';
        del.innerHTML = '&times;';
        chip.appendChild(del);
        box.insertBefore(chip, input);
        input.value = '';
        grMfChipsSync(box);
    });
    document.addEventListener('click', function (ev) {
        var del = ev.target.closest('[data-gr-chip-del]');
        if (del) {
            var box = del.closest('[data-gr-chips]');
            del.closest('[data-gr-chip]').remove();
            grMfChipsSync(box);
            return;
        }
        if (ev.target.closest('#gr-qc-open')) { grMfModal(true); return; }
        if (ev.target.closest('#gr-qc-close') || ev.target.closest('#gr-qc-cancel')) { grMfModal(false); return; }
        if (ev.target.closest('#gr-qc-save')) { grMfQuickCreate(); return; }
        var modal = document.getElementById('gr-qc-modal');
        if (modal && ev.target === modal) grMfModal(false);
    });

    // ── Preview en vivo ──
    function grMfPreview() {
        var f = document.getElementById('gr-mf');
        if (!f) return;
        var g = function (id) { return document.getElementById(id); };
        var c1 = (f.color_primario && f.color_primario.value) || '#4f46e5';
        var c2 = (f.color_secundario && f.color_secundario.value) || '#0ea5e9';
        var head = g('gr-mf-prev-head');
        if (head) head.style.background = 'linear-gradient(100deg,' + c1 + ',' + c2 + ')';
        if (g('gr-mf-prev-sw1')) g('gr-mf-prev-sw1').style.background = c1;
        if (g('gr-mf-prev-sw2')) g('gr-mf-prev-sw2').style.background = c2;
        var l1 = document.querySelector('[data-gr-c1-label]'); if (l1) l1.textContent = c1;
        var l2 = document.querySelector('[data-gr-c2-label]'); if (l2) l2.textContent = c2;
        var nombre = (f.nombre && f.nombre.value.trim()) || 'Nombre de la marca';
        if (g('gr-mf-prev-nombre')) g('gr-mf-prev-nombre').textContent = nombre;
        if (g('gr-mf-prev-ini')) g('gr-mf-prev-ini').textContent = nombre.charAt(0).toUpperCase() || '?';
        if (g('gr-mf-prev-sector')) g('gr-mf-prev-sector').textContent = (f.sector && f.sector.value.trim()) || 'Sector';
        var cliSel = g('gr-mf-cliente');
        if (g('gr-mf-prev-cliente')) {
            g('gr-mf-prev-cliente').textContent = (cliSel && cliSel.selectedIndex > 0)
                ? cliSel.options[cliSel.selectedIndex].text : 'Cliente';
        }
        var logo = (f.logo_url && f.logo_url.value.trim()) || '';
        var img = g('gr-mf-prev-logo'), ini = g('gr-mf-prev-ini');
        if (img && ini) {
            if (logo) { img.src = logo; img.style.display = ''; ini.style.display = 'none'; }
            else { img.style.display = 'none'; ini.style.display = 'inline-flex'; }
        }
        var ico = (f.icono_url && f.icono_url.value.trim()) || '';
        var icoImg = g('gr-mf-prev-icono');
        if (icoImg) {
            if (ico) { icoImg.src = ico; icoImg.style.display = ''; }
            else { icoImg.style.display = 'none'; }
        }
    }
    document.addEventListener('input', function (ev) {
        if (ev.target.closest('#gr-mf')) grMfPreview();
    });
    document.addEventListener('change', function (ev) {
        if (ev.target.closest('#gr-mf')) grMfPreview();
    });

    // ── Mini-modal cliente rápido ──
    function grMfModal(show) {
        var m = document.getElementById('gr-qc-modal');
        if (!m) return;
        m.style.display = show ? 'flex' : 'none';
        if (show) { var n = document.getElementById('gr-qc-name'); if (n) { n.value = ''; setTimeout(function () { n.focus(); }, 50); } }
    }
    function grMfQuickCreate() {
        var name = (document.getElementById('gr-qc-name') || {}).value || '';
        var email = (document.getElementById('gr-qc-email') || {}).value || '';
        var phone = (document.getElementById('gr-qc-phone') || {}).value || '';
        if (!name.trim()) { grToast('El nombre del cliente es obligatorio', false); return; }
        grPost('router.php?view=rrss_marca_form&action=cliente_quick_create', { name: name.trim(), email: email.trim(), phone: phone.trim() })
            .then(function (r) {
                if (!r.ok) { grToast(r.error || 'No se pudo crear el cliente', false); return; }
                var sel = document.getElementById('gr-mf-cliente');
                if (sel) {
                    var opt = document.createElement('option');
                    opt.value = r.id; opt.textContent = r.name; opt.selected = true;
                    sel.appendChild(opt);
                }
                grMfModal(false);
                grToast(r.message || 'Cliente creado');
                grMfPreview();
            });
    }
})();
</script>

<?php gr_shell_close(); ?>
