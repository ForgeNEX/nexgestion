<?php
/**
 * BLOG · Vista blog_post_form: crear / editar post.
 * Editor rico propio (contenteditable + execCommand, sin librerías) ·
 * imagen destacada por archivo o URL · galería dinámica · IA (borrador
 * completo, hashtags/SEO, extracto) · guardar como borrador / publicar /
 * programar. Con errores, el router re-renderiza con
 * $module_action_result = {errors, old} (patrón polizas).
 * Look: design system propio (includes/ui.php).
 */
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/ui.php';

$renderCoreAction = static function (array $definition): string {
    $coreAction = $definition;
    ob_start();
    include dirname(__DIR__, 3) . '/views/partials/core_action.php';
    return (string) ob_get_clean();
};
$renderCoreChoice = static function (array $definition): string {
    $coreFormChoice = $definition;
    ob_start();
    include dirname(__DIR__, 3) . '/views/partials/core_form_choice.php';
    return (string) ob_get_clean();
};

// Sin esquema (módulo no instalado) mostramos aviso, nunca un 500 opaco.
if (!bg_ensure_schema($GLOBALS['pdo'] ?? null)) { echo bg_schema_notice(); return; }

$flash  = $module_action_result ?? null;
$errors = is_array($flash) ? (array)($flash['errors'] ?? []) : [];
$old    = is_array($flash) ? (array)($flash['old'] ?? [])    : [];

$blogId = (int)($_GET['blog_id'] ?? ($old['blog_id'] ?? 0));
$blog   = $blogId ? bg_blog($blogId) : null;
if (!$blog) {
    bg_ui_css();
    echo '<div data-module-root="blog"><div class="bg-wrap"><div class="bg-shell"><div class="bg-card bg-card-pad"><div class="bg-empty">'
       . bg_ico('alert-triangle') . '<p>Blog no encontrado.</p>'
       . '<div style="margin-top:12px">' . $renderCoreAction(['element' => 'a', 'href' => 'router.php?view=blog_panel', 'label' => 'Mis blogs', 'icon' => 'arrow-left', 'variant' => 'ghost', 'size' => 'compact', 'attributes' => ['hx-get' => 'router.php?view=blog_panel', 'hx-target' => '#main-content', 'hx-swap' => 'innerHTML', 'hx-push-url' => 'true']]) . '</div>'
       . '</div></div></div></div></div>';
    return;
}

$id = (int)($old['id'] ?? ($_GET['id'] ?? 0));
$p  = $id ? bg_post($id) : null;
if ($id && (!$p || (int)$p['blog_id'] !== $blogId)) { $id = 0; $p = null; }
$isEdit = $id > 0;

// Prioridad de valores: POST fallido > BD > por defecto
$val = function (string $k, $default = '') use ($old, $p) {
    if (array_key_exists($k, $old)) return (string)$old[$k];
    if ($p && array_key_exists($k, $p) && $p[$k] !== null) return (string)$p[$k];
    return (string)$default;
};

// Interruptor "Mostrar en la web": el post se guarda siempre en el CRM, esto
// solo decide si ese campo se pinta en la web pública/embed (petición del
// usuario: cargar la info en el CRM y elegir qué aparece, sin depender de la
// sección Diseño, que ahora es la propia web destino).
$fieldSwitch = function (string $name) use ($val, $renderCoreChoice) {
    $on = $val($name, '1') !== '0';
    return '<span x-data="{on:' . ($on ? 'true' : 'false') . '}"><input type="hidden" name="' . s($name) . '" value="0">'
         . $renderCoreChoice(['name' => $name, 'value' => '1', 'label' => 'Mostrar en la web', 'checked' => $on, 'attributes' => ['x-model' => 'on']])
         . '</span>';
};

$gallery = [];
if (isset($old['gallery_json'])) $gallery = json_decode((string)$old['gallery_json'], true) ?: [];
elseif ($p) $gallery = json_decode((string)($p['gallery_json'] ?? '[]'), true) ?: [];
$gallery = array_values(array_filter(array_map('strval', (array)$gallery)));

$tagIdsSel = [];
if (isset($old['tag_ids'])) $tagIdsSel = array_map('intval', (array)$old['tag_ids']);
elseif ($p) {
    $st = $pdo->prepare('SELECT tag_id FROM blog_post_tags WHERE post_id = ?');
    $st->execute([$id]);
    $tagIdsSel = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
}

$cats = $pdo->prepare('SELECT * FROM blog_categories WHERE blog_id = ? ORDER BY name');
$cats->execute([$blogId]);
$cats = $cats->fetchAll(PDO::FETCH_ASSOC);
$tags = $pdo->prepare('SELECT * FROM blog_tags WHERE blog_id = ? ORDER BY name');
$tags->execute([$blogId]);
$tags = $tags->fetchAll(PDO::FETCH_ASSOC);

$curStatus  = $val('status', 'draft');
$curCat     = (int)$val('category_id', '0');
$authorDef  = (string)($GLOBALS['current_user']['name'] ?? ($_SESSION['user_name'] ?? ''));
$publishVal = str_replace(' ', 'T', substr($val('publish_at'), 0, 16));
$coverMode  = $val('cover_mode', 'url');
$coverUrl   = $val('cover_url', $isEdit ? (string)($p['cover_image'] ?? '') : '');
$contentVal = isset($old['content_html']) ? (string)$old['content_html'] : (string)($p['content_html'] ?? '');

$fieldError = function (string $k) use ($errors): string {
    return isset($errors[$k])
        ? '<p data-field-err="' . s($k) . '" style="margin-top:6px;font-size:11.5px;color:var(--bg-danger);display:flex;align-items:center;gap:5px">' . bg_ico('circle-x') . s($errors[$k]) . '</p>'
        : '';
};
$errStyle = fn(string $k) => isset($errors[$k]) ? ' style="border-color:var(--bg-danger);box-shadow:0 0 0 3px rgba(220,38,38,.1)"' : '';

$actionBase = 'router.php?view=blog_post_form&blog_id=' . $blogId;

$formCfg = json_encode([
    'coverMode' => in_array($coverMode, ['file', 'url'], true) ? $coverMode : 'url',
    'coverUrl'  => $coverUrl,
    'gallery'   => $gallery,
    'mediaBase' => bg_public_url('blog/media'),
    'aiBase'    => $actionBase,
    'apiBase'   => bg_public_url('blog/api') . '&op=staff_action&ajax=1',
    'blogId'    => $blogId,
    // Guardado por el ENDPOINT PÚBLICO del módulo (blog/api, op=staff_save):
    // el dispatcher de acciones del core devolvía la vista HTML al fetch.
    // blog/api es include+exit del módulo y responde SIEMPRE JSON.
    'saveUrl'   => bg_public_url('blog/api') . '&op=staff_save&ajax=1',
], JSON_UNESCAPED_UNICODE | JSON_HEX_APOS);

bg_ui_css();
?>
<?php require __DIR__ . '/_confirm.php'; ?>
<script data-fragment-script="blog-post-form-def">
window.bgPostForm = function (cfg) {
  return {
    coverMode: cfg.coverMode,
    coverUrl: cfg.coverUrl || '',
    coverFile: '',
    gallery: cfg.gallery.slice(),
    newImg: '',
    dirty: false,
    saving: false,
    ai: { open: false, topic: '', ideas: '', sector: '', urls: '', busy: false, error: '' },
    aiSeo: { busy: false, error: '', seoTitle: '' },
    aiEx: { busy: false, error: '' },
    analyze: { busy: false, error: '', score: null, checks: [] },

    // NUNCA usar this.$root fuera de init(): $root de Alpine se resuelve según
    // desde qué elemento se disparó el evento, no según qué objeto define el
    // método — botones dentro de un sub-x-data (p.ej. el popover «Programar»,
    // que tiene su propio x-data="{sch:...}") acaban con $root apuntando a
    // ESE div en vez de al <form>, y new FormData(this.$root) fallaba con
    // «parameter 1 is not of type HTMLFormElement». formEl() siempre es el
    // formulario real, venga la llamada de donde venga.
    formEl() { return document.getElementById('nxbg-post-form'); },

    init() {
      this.formEl().addEventListener('input',  () => { this.dirty = true; });
      this.formEl().addEventListener('change', () => { this.dirty = true; });
      this.syncGallery();
      this.$watch('gallery', () => this.syncGallery());
    },

    // ── Previsualización de imágenes ─────────────────────────────────────────
    // Externas/data URI se muestran tal cual; las rutas de storage se sirven
    // por el endpoint público blog/media (same-origin), para verse SIEMPRE.
    imgSrc(p) {
      p = (p || '').trim();
      if (!p) return '';
      if (/^(https?:)?\/\//i.test(p) || p.indexOf('data:') === 0) return p;
      const b = cfg.mediaBase || '';
      return b + (b.indexOf('?') >= 0 ? '&' : '?') + 'f=' + encodeURIComponent(p);
    },
    shortName(p) { p = (p || ''); const m = p.split('/'); return m[m.length - 1] || p; },
    // URL de acción staff vía blog/api, con el esquema de la página
    apiUrl(doName) {
      let u = cfg.apiBase + '&do=' + doName;
      if (location.protocol === 'https:' && u.indexOf('http://') === 0) u = 'https://' + u.slice(7);
      return u;
    },
    pickCoverFile(e) {
      const f = e.target.files && e.target.files[0];
      this.coverFile = f ? URL.createObjectURL(f) : '';
      this.dirty = true;
    },

    // ── Galería ──────────────────────────────────────────────────────────────
    syncGallery() {
      const h = document.getElementById('nxbg-gallery-json');
      if (h) h.value = JSON.stringify(this.gallery);
    },
    addImg() {
      const v = (this.newImg || '').trim();
      if (v) { this.gallery.push(v); this.newImg = ''; this.dirty = true; }
    },
    removeImg(i) { this.gallery.splice(i, 1); this.dirty = true; },
    async uploadGalleryFile(e) {
      const f = e.detail ? e.detail.file : (e.target.files && e.target.files[0]);
      if (!f) return;
      const fd = new FormData(); fd.append('file', f);
      const r = await fetch(this.apiUrl('blog_upload_image'), { method: 'POST', body: fd }).then(x => x.json()).catch(() => null);
      if (e.detail && e.detail.pond && e.detail.fileItem) e.detail.pond.removeFile(e.detail.fileItem.id);
      else e.target.value = '';
      if (r && r.ok && r.path) { this.gallery.push(r.path); this.dirty = true; }
      else this.toast(r && r.error ? r.error : 'No se pudo subir la imagen', 'error');
    },
    handleGalleryFilePond(e) {
      const detail = e.detail || {};
      if (!detail.input || detail.input.id !== 'nxbg-gallery-upload' || !this.formEl().contains(detail.input) || detail.error || !detail.fileItem || !detail.fileItem.file) return;
      this.uploadGalleryFile({ detail: { file: detail.fileItem.file, pond: detail.pond, fileItem: detail.fileItem } });
    },

    // ── Editor rico ──────────────────────────────────────────────────────────
    cmd(name, val) {
      document.getElementById('nxbg-editor').focus();
      document.execCommand(name, false, val || null);
      this.syncContent();
    },
    cmdLink() {
      const url = prompt('URL del enlace:', 'https://');
      if (url) this.cmd('createLink', url);
    },
    cmdImage() {
      const url = prompt('URL de la imagen:', 'https://');
      if (url) this.cmd('insertImage', url);
    },
    cmdBlock(tag) {
      document.getElementById('nxbg-editor').focus();
      document.execCommand('formatBlock', false, '<' + tag + '>');
      this.syncContent();
    },
    syncContent() {
      const ed = document.getElementById('nxbg-editor');
      const ta = document.getElementById('nxbg-content-html');
      if (ed && ta) ta.value = ed.innerHTML;
      this.dirty = true;
    },

    // ── Slug automático desde el título (si está vacío) ─────────────────────
    autoSlug() {
      const t = this.$refs.title.value;
      const slugI = this.$refs.slug;
      if (!slugI || slugI.dataset.touched === '1') return;
      slugI.value = t.toLowerCase()
        .replace(/[áà]/g, 'a').replace(/[éè]/g, 'e').replace(/[íì]/g, 'i')
        .replace(/[óò]/g, 'o').replace(/[úù]/g, 'u').replace(/ñ/g, 'n')
        .replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 120);
    },

    // ── IA: escribir el post ─────────────────────────────────────────────────
    async aiWrite() {
      if (!this.ai.topic.trim()) { this.ai.error = 'Indica al menos el tema del artículo.'; return; }
      this.ai.busy = true; this.ai.error = '';
      const fd = new FormData();
      fd.append('blog_id', cfg.blogId);
      fd.append('topic', this.ai.topic);
      fd.append('ideas', this.ai.ideas);
      fd.append('sector', this.ai.sector);
      fd.append('competitor_urls', this.ai.urls);
      const r = await fetch(this.apiUrl('blog_ai_write'), { method: 'POST', body: fd }).then(x => x.json()).catch(() => null);
      this.ai.busy = false;
      if (!r || !r.ok || !r.post) { this.ai.error = (r && r.error) ? r.error : 'La IA no ha respondido. Inténtalo de nuevo.'; return; }
      const post = r.post;
      if (post.title)   { this.$refs.title.value = post.title; this.autoSlug(); }
      if (post.excerpt) document.getElementById('nxbg-excerpt').value = post.excerpt;
      if (post.content_html) {
        document.getElementById('nxbg-editor').innerHTML = post.content_html;
        this.syncContent();
      }
      if (post.hashtags && post.hashtags.length) document.getElementById('nxbg-hashtags').value = post.hashtags.join(' ');
      this.dirty = true;
      this.toast(r.engine === 'local'
        ? 'Borrador generado (motor local: la IA externa no está disponible ahora mismo). Revísalo antes de publicar.'
        : 'Borrador generado con IA. Revísalo antes de publicar.', 'success');
    },

    // ── IA: hashtags + título SEO ────────────────────────────────────────────
    async aiSuggestSeo() {
      this.aiSeo.busy = true; this.aiSeo.error = ''; this.aiSeo.seoTitle = '';
      const fd = new FormData();
      fd.append('title', this.$refs.title.value);
      fd.append('content', document.getElementById('nxbg-editor').innerText.slice(0, 6000));
      const r = await fetch(this.apiUrl('blog_ai_seo'), { method: 'POST', body: fd }).then(x => x.json()).catch(() => null);
      this.aiSeo.busy = false;
      if (!r || !r.ok) { this.aiSeo.error = (r && r.error) ? r.error : 'La IA no ha respondido.'; return; }
      if (r.hashtags && r.hashtags.length) { document.getElementById('nxbg-hashtags').value = r.hashtags.join(' '); this.dirty = true; }
      if (r.seo_title) this.aiSeo.seoTitle = r.seo_title;
    },
    applySeoTitle() {
      if (this.aiSeo.seoTitle) { this.$refs.title.value = this.aiSeo.seoTitle; this.autoSlug(); this.aiSeo.seoTitle = ''; this.dirty = true; }
    },

    // ── IA: extracto automático ──────────────────────────────────────────────
    async aiExcerpt() {
      this.aiEx.busy = true; this.aiEx.error = '';
      const fd = new FormData();
      fd.append('content', document.getElementById('nxbg-editor').innerText.slice(0, 6000));
      const r = await fetch(this.apiUrl('blog_ai_excerpt'), { method: 'POST', body: fd }).then(x => x.json()).catch(() => null);
      this.aiEx.busy = false;
      if (!r || !r.ok || !r.excerpt) { this.aiEx.error = (r && r.error) ? r.error : 'La IA no ha respondido.'; return; }
      document.getElementById('nxbg-excerpt').value = r.excerpt;
      this.dirty = true;
    },

    // ── IA/heurística: analizar estructura y SEO del borrador actual ────────
    async analyzePost() {
      this.analyze.busy = true; this.analyze.error = ''; this.analyze.checks = []; this.analyze.score = null;
      const fd = new FormData();
      fd.append('title', this.$refs.title.value);
      fd.append('excerpt', document.getElementById('nxbg-excerpt').value);
      fd.append('hashtags', document.getElementById('nxbg-hashtags').value);
      fd.append('content', document.getElementById('nxbg-editor').innerHTML);
      const r = await fetch(this.apiUrl('blog_post_analyze'), { method: 'POST', body: fd }).then(x => x.json()).catch(() => null);
      this.analyze.busy = false;
      if (!r || !r.ok) { this.analyze.error = (r && r.error) ? r.error : 'No se pudo analizar el post.'; return; }
      this.analyze.score = r.score;
      this.analyze.checks = r.checks || [];
    },

    toast(msg, type) {
      // Toast propio del módulo (no dependemos de que el shell escuche cp-toast)
      const t = document.createElement('div');
      t.className = 'bg-toast' + (type === 'error' ? ' is-err' : '');
      t.textContent = msg;
      (document.getElementById('nxbg-post-form') || document.body).appendChild(t);
      requestAnimationFrame(() => t.classList.add('is-on'));
      setTimeout(() => { t.classList.remove('is-on'); setTimeout(() => t.remove(), 300); }, 3800);
    },
    showErrors(errs) {
      // Quita mensajes de un intento anterior (los del servidor en la carga
      // inicial y los que haya pintado esta misma función antes).
      this.formEl().querySelectorAll('[data-field-err]').forEach(n => n.remove());
      const keys = Object.keys(errs || {});
      keys.forEach(k => {
        const el = this.formEl().querySelector('[name="' + k + '"]');
        if (!el) return;
        el.style.borderColor = 'var(--bg-danger)';
        const p = document.createElement('p');
        p.setAttribute('data-field-err', k);
        p.style.cssText = 'margin-top:6px;font-size:11.5px;color:var(--bg-danger)';
        p.textContent = errs[k];
        el.insertAdjacentElement('afterend', p);
      });
      if (keys.length) {
        const first = this.formEl().querySelector('[name="' + keys[0] + '"]');
        if (first && first.scrollIntoView) first.scrollIntoView({ behavior: 'smooth', block: 'center' });
      }
    },
    // Guardado por fetch() DIRECTO (sin htmx): en el CRM real el shell abortaba
    // el POST del formulario (htmx:sendAbort) y parecía que no guardaba.
    async save(mode) {
      if (this.saving) return;                 // anti doble clic
      this.$refs.saveMode.value = mode;
      this.syncContent();
      this.saving = true;
      // La URL siempre con el MISMO esquema que la página (una URL http:// en
      // página https la bloquea el navegador: «Failed to fetch»)
      let saveUrl = cfg.saveUrl;
      if (location.protocol === 'https:' && saveUrl.indexOf('http://') === 0) {
        saveUrl = 'https://' + saveUrl.slice(7);
      }
      let d = null, status = 0, txt = '';
      try {
        const r = await fetch(saveUrl, {
          method: 'POST',
          body: new FormData(this.formEl()),
          headers: { 'Accept': 'application/json' },
          credentials: 'same-origin'
        });
        status = r.status;
        txt = await r.text();
        try { d = JSON.parse(txt); } catch (e) {
          // JSON embebido entre avisos/HTML del core (defensa extra)
          const m = txt.match(/\{"ok"[\s\S]*?\}(?=\s*$)/) || txt.match(/\{"ok".*\}/);
          if (m) { try { d = JSON.parse(m[0]); } catch (e2) { d = null; } }
        }
      } catch (e) {
        this.saving = false;
        console.error('[blog] Fallo de red al guardar. URL:', saveUrl, e);
        this.toast('Error de red al guardar: ' + e.message, 'error');
        return;
      }
      const stMap = { publish: 'published', schedule: 'scheduled', draft: 'draft' };
      if (d && d.ok) {
        this.saving = false;
        this.dirty = false;
        this.toast(d.msg || 'Guardado correctamente.', 'success');
        this.goList(mode === 'keep' ? 'kept' : (d.status || stMap[mode] || '1'));
      } else if (d && d.errors) {
        this.saving = false;
        // El motivo concreto (p.ej. «Formato de imagen no admitido») importa
        // más que el recuento genérico de errores: se prioriza en el toast.
        const msgs = Object.values(d.errors).join(' ');
        this.toast(msgs || d.msg || 'Revisa los campos marcados.', 'error');
        this.showErrors(d.errors);
      } else if (d && (d.error || d.msg)) {
        this.saving = false;
        this.toast('No se pudo guardar: ' + (d.error || d.msg), 'error');
      } else {
        // Respuesta ilegible: volcarla a consola y comprobar en el listado si
        // el post se guardó de todos modos (el core a veces responde HTML).
        console.error('[blog] Respuesta no-JSON al guardar (HTTP ' + status + '):', (txt || '').slice(0, 800));
        const okSaved = await this.checkSaved();
        this.saving = false;
        if (okSaved) {
          this.dirty = false;
          this.toast('Guardado correctamente (verificado en el listado).', 'success');
          this.goList(mode === 'keep' ? 'kept' : (stMap[mode] || '1'));
        } else {
          this.toast('No se pudo guardar (HTTP ' + status + '). Abre la consola (F12): ahí está la respuesta del servidor.', 'error');
        }
      }
    },
    goList(st) {
      const dest = 'router.php?view=blog_posts&blog_id=' + cfg.blogId + '&saved=' + encodeURIComponent(st || '1');
      setTimeout(() => {
        if (window.htmx && document.getElementById('main-content')) {
          try { history.pushState({}, '', dest); } catch (e) {}
          htmx.ajax('GET', dest, { target: '#main-content', swap: 'innerHTML' })
            .catch(function () { window.location.href = dest; });
        } else {
          window.location.href = dest;
        }
      }, 450);
    },
    // ¿Existe ya el post en el listado? (verificación tras respuesta ilegible)
    async checkSaved() {
      try {
        const slug  = (this.formEl().querySelector('[name="slug"]').value || '').trim();
        const title = (this.$refs.title.value || '').trim();
        if (!slug && !title) return false;
        const u = 'router.php?view=blog_posts&blog_id=' + cfg.blogId + '&partial=table&q=' + encodeURIComponent(title || slug);
        const r = await fetch(u, { credentials: 'same-origin', headers: { 'HX-Request': 'true' } });
        const h = await r.text();
        return slug ? h.indexOf('/' + slug + '<') >= 0 : (title !== '' && h.indexOf(title) >= 0);
      } catch (e) { return false; }
    },
    cancelForm() {
      var go = function () { htmx.ajax('GET', 'router.php?view=blog_posts&blog_id=' + cfg.blogId, { target: '#main-content', swap: 'innerHTML' }); };
      if (!this.dirty) { go(); return; }
      bgConfirm('Hay cambios sin guardar. ¿Descartar los cambios?').then(function (ok) { if (ok) go(); });
    }
  };
};

window.crmAlpineFactory('bgPostForm', window.bgPostForm);
</script>

<script data-fragment-script="blog-post-form-filepond">
var form = document.getElementById('nxbg-post-form');
if (form && window.CoreFilePond) window.CoreFilePond.mount(form);
</script>

<style>
/* Editor rico: estilos del área editable (scoped bajo el módulo) */
[data-module-root="blog"] #nxbg-editor{min-height:300px;padding:16px 18px;font-size:14px;line-height:1.65;outline:none;color:var(--bg-ink);}
[data-module-root="blog"] #nxbg-editor:empty::before{content:attr(data-placeholder);color:var(--bg-faint);}
[data-module-root="blog"] #nxbg-editor h2{font-size:1.25rem;font-weight:700;margin:16px 0 6px;}
[data-module-root="blog"] #nxbg-editor h3{font-size:1.05rem;font-weight:700;margin:12px 0 4px;}
[data-module-root="blog"] #nxbg-editor ul{list-style:disc;padding-left:22px;margin:8px 0;}
[data-module-root="blog"] #nxbg-editor ol{list-style:decimal;padding-left:22px;margin:8px 0;}
[data-module-root="blog"] #nxbg-editor a{color:var(--bg-accent);text-decoration:underline;}
[data-module-root="blog"] #nxbg-editor img{max-width:100%;border-radius:8px;margin:8px 0;}
[data-module-root="blog"] .bg-toolbar{display:flex;flex-wrap:wrap;align-items:center;gap:2px;padding:7px 8px;border-bottom:1px solid var(--bg-line);background:#f8fafc;}
[data-module-root="blog"] .bg-tsep{width:1px;height:18px;background:var(--bg-line);margin:0 4px;}
[data-module-root="blog"] .bg-ai-card{background:linear-gradient(135deg,#f5f3ff,#eef2ff);border:1px solid #ddd6fe;}
[data-module-root="blog"] .bg-spin{width:14px;height:14px;border:2px solid rgba(255,255,255,.4);border-top-color:#fff;border-radius:999px;animation:bgspin .7s linear infinite;}
@keyframes bgspin{to{transform:rotate(360deg)}}
[data-module-root="blog"] .bg-form-grid{display:grid;grid-template-columns:2fr 1fr;gap:16px;align-items:start;}
@media(max-width:1000px){[data-module-root="blog"] .bg-form-grid{grid-template-columns:1fr;}}
[data-module-root="blog"] .bg-tagpick{display:inline-flex;align-items:center;gap:5px;padding:5px 9px;border-radius:8px;border:1px solid var(--bg-line);font-size:12px;cursor:pointer;}
[data-module-root="blog"] .bg-tagpick:has(:checked){border-color:var(--bg-accent-line);background:var(--bg-accent-soft);color:var(--bg-accent-ink);}
</style>

<?php /* SIN hx-post: en el CRM real el shell (SSE/extensiones htmx) abortaba el
         POST del formulario (htmx:sendAbort nada más enviarlo) y el post nunca
         se guardaba. El guardado va ahora por fetch() directo en save(). */ ?>
<form id="nxbg-post-form" data-module-root="blog" hx-history="false" @core:filepond:addfile.window="handleGalleryFilePond($event)"
      x-data='bgPostForm(<?php echo $formCfg; ?>)'
      @submit.prevent
      action="#" method="POST" enctype="multipart/form-data">
  <input type="hidden" name="id" value="<?php echo $id; ?>">
  <input type="hidden" name="blog_id" value="<?php echo $blogId; ?>">
  <input type="hidden" name="save_mode" value="" x-ref="saveMode">
  <input type="hidden" name="gallery_json" id="nxbg-gallery-json" value="<?php echo s(json_encode($gallery, JSON_UNESCAPED_UNICODE)); ?>">
  <textarea name="content_html" id="nxbg-content-html" class="<?php echo s(ui_field_classes('textarea')); ?>" style="display:none" hidden><?php echo s($contentVal); ?></textarea>

  <div class="bg-wrap"><div class="bg-shell">

    <!-- Cabecera: fija arriba al hacer scroll para que «Guardar cambios» /
         «Publicar ahora» sigan al alcance aunque estés editando algo más
         abajo (imagen, hashtags…) y no haga falta volver a subir del todo. -->
    <div class="bg-row-between" style="position:sticky;top:0;z-index:30;background:var(--bg-bgpage);padding:10px 0;margin:-10px 0 -4px;border-bottom:1px solid var(--bg-line-soft)">
      <div class="bg-row" style="align-items:center;gap:14px">
        <?php echo $renderCoreAction(['label' => 'Volver', 'icon' => 'arrow-left', 'size' => 'compact', 'attributes' => ['x-on:click' => 'cancelForm()']]); ?>
        <div>
          <p class="bg-eyebrow"><?php echo s((string)$blog['name']); ?></p>
          <h1 class="bg-h1" style="margin-top:2px;display:flex;align-items:center;gap:9px"><?php echo bg_ico('file-pen'); ?> <?php echo $isEdit ? 'Editar post' : 'Nuevo post'; ?></h1>
        </div>
      </div>
      <div class="bg-row" style="align-items:center">
        <?php echo $renderCoreAction(['label' => 'Guardar borrador', 'icon' => 'save', 'attributes' => ['id' => 'bg-guide-borrador', 'x-on:click' => "save('draft')", ':disabled' => 'saving']]); ?>
        <!-- Programar: la fecha vive AQUÍ (popover), no hay tarjeta aparte -->
        <div class="bg-dd" id="bg-guide-programar" x-data="{ sch:<?php echo isset($errors['publish_at']) ? 'true' : 'false'; ?> }" @keydown.escape.window="sch=false">
          <?php echo $renderCoreAction(['label' => 'Programar', 'icon' => 'clock', 'variant' => 'secondary', 'attributes' => ['x-on:click' => 'sch=!sch', 'aria-expanded' => 'sch']]); ?>
          <div class="bg-dd-menu" style="width:270px;padding:14px" x-show="sch" x-cloak @click.outside="sch=false" x-transition.opacity.duration.150ms>
            <label for="nxbg-publish-at" class="<?php echo s(ui_field_label_classes()); ?>">Fecha y hora de publicación</label>
            <input id="nxbg-publish-at" type="datetime-local" name="publish_at" value="<?php echo s($publishVal); ?>" class="<?php echo s(ui_field_classes('text')); ?>"<?php echo $errStyle('publish_at'); ?>>
            <?php echo $fieldError('publish_at'); ?>
            <p class="bg-hint">El post se publicará automáticamente en esa fecha.</p>
            <div style="margin-top:10px"><?php echo $renderCoreAction(['label' => 'Programar publicación', 'icon' => 'clock', 'variant' => 'primary', 'size' => 'compact', 'attributes' => [':disabled' => 'saving', 'x-on:click' => "sch=false; save('schedule')"]]); ?></div>
          </div>
        </div>
        <button type="button" @click="save('publish')" :disabled="saving" id="bg-guide-publicar" class="<?php echo s(ui_button_classes($isEdit ? 'secondary' : 'primary')); ?>">
          <?php echo bg_ico('send'); ?> <span x-text="saving ? 'Publicando…' : 'Publicar ahora'">Publicar ahora</span></button>
        <?php if ($isEdit): ?>
        <button type="button" @click="save('keep')" :disabled="saving" id="bg-guide-guardar" class="<?php echo s(ui_button_classes('primary')); ?>">
          <?php echo bg_ico('save'); ?> <span x-text="saving ? 'Guardando…' : 'Guardar cambios'">Guardar cambios</span></button>
        <?php endif; ?>
        <?php echo bg_guide_button('post_form'); ?>
      </div>
    </div>

    <?php
    $flashMsg  = is_array($flash) ? (string)($flash['msg'] ?? '') : '';
    $flashErr  = is_array($flash) && (string)($flash['type'] ?? '') === 'error';
    if ($errors || $flashErr): ?>
    <div class="bg-note" style="color:var(--bg-danger);background:var(--bg-danger-soft);border-color:var(--bg-danger-line)">
      <?php echo bg_ico('alert-circle'); ?>
      <?php echo $flashErr && $flashMsg !== '' ? s($flashMsg) : ('Revisa los campos marcados: hay ' . count($errors) . ' error(es).'); ?>
    </div>
    <?php endif; ?>

    <div class="bg-form-grid">
      <!-- ── Columna principal ─────────────────────────────────────────────── -->
      <div class="bg-stack">

        <div class="bg-card bg-card-bd">
          <div class="bg-field">
            <div class="bg-row-between" style="align-items:center;margin-bottom:6px">
              <label for="nxbg-title" class="<?php echo s(ui_field_label_classes()); ?>">Título</label>
              <?php echo $fieldSwitch('show_title'); ?>
            </div>
            <input id="nxbg-title" type="text" name="title" x-ref="title" @input="autoSlug()" value="<?php echo s($val('title')); ?>"
                   class="<?php echo s(ui_field_classes('text')); ?>" style="font-size:15px;font-weight:600"<?php echo $errStyle('title'); ?> placeholder="Título del artículo (opcional: si conectas la web destino puedes dejarlo así)…">
            <?php echo $fieldError('title'); ?>
          </div>
          <div class="bg-grid-2" style="margin-top:14px">
            <div class="bg-field" style="margin-top:0"><label for="nxbg-slug" class="<?php echo s(ui_field_label_classes()); ?>">URL amigable (slug)</label>
              <input id="nxbg-slug" type="text" name="slug" x-ref="slug" @input="$refs.slug.dataset.touched='1'"
                     data-touched="<?php echo $val('slug') !== '' ? '1' : '0'; ?>"
                     value="<?php echo s($val('slug')); ?>" class="<?php echo s(ui_field_classes('text')); ?>"<?php echo $errStyle('slug'); ?> placeholder="se-genera-del-titulo">
              <?php echo $fieldError('slug'); ?>
            </div>
            <div class="bg-field" style="margin-top:0"><label for="nxbg-author" class="<?php echo s(ui_field_label_classes()); ?>">Autor</label>
              <input id="nxbg-author" type="text" name="author" value="<?php echo s($val('author', $authorDef)); ?>" class="<?php echo s(ui_field_classes('text')); ?>" placeholder="Nombre del autor">
            </div>
          </div>
        </div>

        <!-- Contenido: editor rico propio -->
        <div id="bg-guide-editor" class="bg-card" style="overflow:hidden"<?php echo isset($errors['content_html']) ? ' style="border-color:var(--bg-danger)"' : ''; ?>>
          <div class="bg-card-hd" style="padding:14px 18px 12px"><p class="bg-eyebrow">Contenido</p><h2 class="bg-h2" style="margin-top:3px">Cuerpo del artículo</h2></div>
          <div class="bg-toolbar">
            <?php echo $renderCoreAction(['label' => 'Negrita', 'icon' => 'bold', 'variant' => 'ghost', 'size' => 'icon', 'attributes' => ['title' => 'Negrita', 'x-on:click' => "cmd('bold')"]]); ?>
            <?php echo $renderCoreAction(['label' => 'Cursiva', 'icon' => 'italic', 'variant' => 'ghost', 'size' => 'icon', 'attributes' => ['title' => 'Cursiva', 'x-on:click' => "cmd('italic')"]]); ?>
            <span class="bg-tsep"></span>
            <button type="button" @click="cmdBlock('h2')" class="<?php echo s(ui_button_classes('ghost', 'sm')); ?>" title="Título H2">H2</button>
            <button type="button" @click="cmdBlock('h3')" class="<?php echo s(ui_button_classes('ghost', 'sm')); ?>" title="Título H3">H3</button>
            <button type="button" @click="cmdBlock('p')" class="<?php echo s(ui_button_classes('ghost', 'sm')); ?>" title="Párrafo">¶</button>
            <span class="bg-tsep"></span>
            <?php echo $renderCoreAction(['label' => 'Lista', 'icon' => 'list', 'variant' => 'ghost', 'size' => 'icon', 'attributes' => ['title' => 'Lista', 'x-on:click' => "cmd('insertUnorderedList')"]]); ?>
            <?php echo $renderCoreAction(['label' => 'Lista numerada', 'icon' => 'list-ordered', 'variant' => 'ghost', 'size' => 'icon', 'attributes' => ['title' => 'Lista numerada', 'x-on:click' => "cmd('insertOrderedList')"]]); ?>
            <span class="bg-tsep"></span>
            <?php echo $renderCoreAction(['label' => 'Enlace', 'icon' => 'link', 'variant' => 'ghost', 'size' => 'icon', 'attributes' => ['title' => 'Enlace', 'x-on:click' => 'cmdLink()']]); ?>
            <?php echo $renderCoreAction(['label' => 'Imagen por URL', 'icon' => 'image-plus', 'variant' => 'ghost', 'size' => 'icon', 'attributes' => ['title' => 'Imagen por URL', 'x-on:click' => 'cmdImage()']]); ?>
            <span class="bg-tsep"></span>
            <?php echo $renderCoreAction(['label' => 'Quitar formato', 'icon' => 'remove-formatting', 'variant' => 'ghost', 'size' => 'icon', 'attributes' => ['title' => 'Quitar formato', 'x-on:click' => "cmd('removeFormat')"]]); ?>
          </div>
          <div id="nxbg-editor" contenteditable="true" @input="syncContent()" @blur="syncContent()"
               data-placeholder="Escribe aquí el contenido del post…"><?php echo $contentVal; ?></div>
          <?php if (isset($errors['content_html'])): ?>
          <p style="padding:0 18px 10px;font-size:11.5px;color:var(--bg-danger)"><?php echo s($errors['content_html']); ?></p>
          <?php endif; ?>
        </div>

        <!-- Extracto -->
        <div id="bg-guide-extracto" class="bg-card bg-card-bd">
          <div class="bg-row-between" style="align-items:center;margin-bottom:8px;flex-wrap:wrap;gap:8px">
            <label for="nxbg-excerpt" class="<?php echo s(ui_field_label_classes()); ?>">Extracto / resumen (se muestra en la portada)</label>
            <div class="bg-row" style="align-items:center;gap:14px">
              <?php echo $fieldSwitch('show_excerpt'); ?>
              <button type="button" @click="aiExcerpt()" :disabled="aiEx.busy" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>">
                <?php echo bg_ico('sparkles'); ?> <span x-text="aiEx.busy ? 'Generando…' : 'Generar con IA'"></span>
              </button>
            </div>
          </div>
          <textarea name="excerpt" id="nxbg-excerpt" rows="2" class="<?php echo s(ui_field_classes('textarea')); ?>" style="min-height:60px" placeholder="Resumen corto del artículo…"><?php echo s($val('excerpt')); ?></textarea>
          <p x-show="aiEx.error" x-cloak x-text="aiEx.error" style="margin-top:6px;font-size:11.5px;color:var(--bg-danger)"></p>
        </div>

        <!-- Hashtags -->
        <div class="bg-card bg-card-bd">
          <div class="bg-row-between" style="align-items:center;margin-bottom:8px;flex-wrap:wrap;gap:8px">
            <label for="nxbg-hashtags" class="<?php echo s(ui_field_label_classes()); ?>">Hashtags</label>
            <div class="bg-row" style="align-items:center;gap:14px">
              <?php echo $fieldSwitch('show_hashtags'); ?>
              <button type="button" @click="aiSuggestSeo()" :disabled="aiSeo.busy" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>">
                <?php echo bg_ico('sparkles'); ?> <span x-text="aiSeo.busy ? 'Analizando…' : 'Sugerir con IA'"></span>
              </button>
            </div>
          </div>
          <input type="text" name="hashtags" id="nxbg-hashtags" value="<?php echo s($val('hashtags')); ?>" class="<?php echo s(ui_field_classes('text')); ?>" placeholder="#consejos #mascotas — separados por espacios">
          <p x-show="aiSeo.error" x-cloak x-text="aiSeo.error" style="margin-top:6px;font-size:11.5px;color:var(--bg-danger)"></p>
          <div x-show="aiSeo.seoTitle" x-cloak style="margin-top:10px;display:flex;align-items:center;gap:9px;background:#f5f3ff;border:1px solid #ddd6fe;border-radius:9px;padding:9px 11px">
            <?php echo bg_ico('lightbulb'); ?>
            <p style="font-size:12px;color:#5b21b6;flex:1">Título SEO sugerido: <strong x-text="aiSeo.seoTitle"></strong></p>
            <?php echo $renderCoreAction(['label' => 'Aplicar', 'variant' => 'primary', 'size' => 'compact', 'attributes' => ['x-on:click' => 'applySeoTitle()']]); ?>
          </div>
        </div>
      </div>

      <!-- ── Columna lateral ────────────────────────────────────────────────── -->
      <div class="bg-stack">

        <!-- Escribir con IA -->
        <div id="bg-guide-ia" class="bg-card bg-ai-card bg-card-bd">
          <?php echo $renderCoreAction(['label' => 'Escribir el post con IA', 'icon' => 'sparkles', 'variant' => 'ghost', 'attributes' => ['x-on:click' => 'ai.open=!ai.open', ':aria-expanded' => 'ai.open.toString()']]); ?>
          <div x-show="ai.open" x-cloak style="margin-top:14px;display:flex;flex-direction:column;gap:11px">
            <p style="font-size:11.5px;color:#7c3aed">La IA analiza la estructura SEO que mejor funciona en tu sector y la replica adaptada a tu contenido.</p>
            <div><label for="nxbg-ai-topic" class="<?php echo s(ui_field_label_classes()); ?>">Tema del artículo *</label>
              <input id="nxbg-ai-topic" type="text" x-model="ai.topic" class="<?php echo s(ui_field_classes('text')); ?>" placeholder="Ej.: cómo cuidar a un cachorro en verano"></div>
            <div><label for="nxbg-ai-ideas" class="<?php echo s(ui_field_label_classes()); ?>">Ideas / puntos a incluir</label>
              <textarea id="nxbg-ai-ideas" x-model="ai.ideas" rows="2" class="<?php echo s(ui_field_classes('textarea')); ?>" style="min-height:54px" placeholder="Una idea por línea…"></textarea></div>
            <div><label for="nxbg-ai-sector" class="<?php echo s(ui_field_label_classes()); ?>">Sector</label>
              <input id="nxbg-ai-sector" type="text" x-model="ai.sector" class="<?php echo s(ui_field_classes('text')); ?>" placeholder="Ej.: clínica veterinaria"></div>
            <div><label for="nxbg-ai-urls" class="<?php echo s(ui_field_label_classes()); ?>">URLs de blogs de la competencia (opcional)</label>
              <textarea id="nxbg-ai-urls" x-model="ai.urls" rows="2" class="<?php echo s(ui_field_classes('textarea')); ?>" style="min-height:54px" placeholder="https://… (una por línea) — la IA clona su estructura SEO"></textarea></div>
            <button type="button" @click="aiWrite()" :disabled="ai.busy" class="<?php echo s(ui_button_classes('primary')); ?> w-full">
              <span x-show="!ai.busy" style="display:inline-flex"><?php echo bg_ico('sparkles'); ?></span>
              <span x-show="ai.busy" class="bg-spin"></span>
              <span x-text="ai.busy ? 'Generando artículo…' : 'Generar borrador'"></span>
            </button>
            <p x-show="ai.error" x-cloak x-text="ai.error" style="font-size:11.5px;color:var(--bg-danger);background:var(--bg-danger-soft);border:1px solid var(--bg-danger-line);border-radius:8px;padding:8px 10px"></p>
          </div>
        </div>

        <!-- Analizar estructura y SEO -->
        <div id="bg-guide-analizar" class="bg-card bg-card-bd">
          <p class="bg-h3" style="margin-bottom:10px;display:flex;align-items:center;gap:8px"><?php echo bg_ico('search'); ?> Analizar estructura y SEO</p>
          <p class="bg-hint" style="margin-top:0">Revisa título, extracto, longitud, encabezados, imágenes y hashtags antes de publicar.</p>
          <button type="button" @click="analyzePost()" :disabled="analyze.busy" class="<?php echo s(ui_button_classes('secondary')); ?> w-full">
            <span x-show="!analyze.busy" style="display:inline-flex"><?php echo bg_ico('search'); ?></span>
            <span x-show="analyze.busy" class="bg-spin"></span>
            <span x-text="analyze.busy ? 'Analizando…' : 'Analizar post'"></span>
          </button>
          <p x-show="analyze.error" x-cloak x-text="analyze.error" style="margin-top:10px;font-size:11.5px;color:var(--bg-danger);background:var(--bg-danger-soft);border:1px solid var(--bg-danger-line);border-radius:8px;padding:8px 10px"></p>
          <div x-show="analyze.score !== null" x-cloak style="margin-top:14px">
            <div class="bg-row" style="align-items:center;gap:10px;margin-bottom:10px">
              <span class="bg-h2" style="margin:0" x-text="analyze.score + '/100'"></span>
              <span class="bg-muted" style="font-size:11.5px">puntuación de estructura y SEO</span>
            </div>
            <template x-for="c in analyze.checks" :key="c.label">
              <div style="display:flex;gap:8px;padding:7px 0;border-bottom:1px solid var(--bg-line-soft)">
                <span :style="'flex:none;width:9px;height:9px;margin-top:4px;border-radius:99px;background:' + (c.status==='ok' ? 'var(--bg-ok)' : (c.status==='bad' ? 'var(--bg-danger)' : 'var(--bg-warn)'))"></span>
                <div style="flex:1">
                  <p style="font-size:12.5px;font-weight:700;margin:0" x-text="c.label"></p>
                  <p class="bg-muted" style="font-size:11.5px;margin:2px 0 0" x-text="c.hint"></p>
                </div>
              </div>
            </template>
          </div>
        </div>

        <?php if (!$isEdit): ?>
        <?php /* Post NUEVO: sin tarjeta Publicación — los botones de la cabecera
                 deciden todo y la fecha vive en el popover de «Programar». */ ?>
        <input type="hidden" name="status" value="draft">
        <?php else: ?>
        <!-- Publicación (solo en edición): estado del post ya existente -->
        <div class="bg-card bg-card-bd">
          <p class="bg-h3" style="margin-bottom:12px;display:flex;align-items:center;gap:8px"><?php echo bg_ico('calendar-clock'); ?> Publicación</p>
          <div class="bg-field" style="margin-top:0">
            <label for="nxbg-post-status" class="<?php echo s(ui_field_label_classes()); ?>">Estado actual</label>
            <div class="bg-row" style="align-items:center;gap:10px">
              <?php echo bg_status_badge($curStatus); ?>
              <select id="nxbg-post-status" name="status" data-core-select="1" data-core-select-search="false" class="<?php echo s(ui_field_classes('select', 'md', 'auto')); ?>">
                <option value="draft" <?php echo $curStatus === 'draft' ? 'selected' : ''; ?>>Borrador (oculto)</option>
                <option value="scheduled" <?php echo $curStatus === 'scheduled' ? 'selected' : ''; ?>>Programado</option>
                <option value="published" <?php echo $curStatus === 'published' ? 'selected' : ''; ?>>Publicado (visible)</option>
              </select>
            </div>
            <p class="bg-hint">Los botones de arriba tienen prioridad: «Publicar ahora» siempre publica.</p>
          </div>
        </div>
        <?php endif; ?>

        <!-- Imagen destacada -->
        <div id="bg-guide-portada" class="bg-card bg-card-bd">
          <p class="bg-h3" style="margin-bottom:12px;display:flex;align-items:center;gap:8px"><?php echo bg_ico('image'); ?> Imagen destacada</p>
          <input type="hidden" name="cover_mode" :value="coverMode">
          <div style="display:flex;gap:12px;margin-bottom:12px" role="group" aria-label="Método de imagen destacada">
            <?php echo $renderCoreChoice(['type' => 'radio', 'value' => 'url', 'label' => 'URL', 'checked' => $coverMode === 'url', 'attributes' => ['x-model' => 'coverMode']]); ?>
            <?php echo $renderCoreChoice(['type' => 'radio', 'value' => 'file', 'label' => 'Subir archivo', 'checked' => $coverMode === 'file', 'attributes' => ['x-model' => 'coverMode']]); ?>
          </div>
          <div x-show="coverMode==='url'">
            <input type="url" name="cover_url" x-model="coverUrl" class="<?php echo s(ui_field_classes('text')); ?>" placeholder="https://…/imagen.jpg">
            <img x-show="coverUrl" x-cloak :src="imgSrc(coverUrl)" alt="Vista previa"
                 style="margin-top:10px;width:160px;height:100px;object-fit:cover;border-radius:8px;border:1px solid var(--bg-line);display:block;background:#f1f5f9"
                 onerror="this.style.display='none'" onload="this.style.display=''">
          </div>
          <div x-show="coverMode==='file'" x-cloak>
            <input type="file" name="cover_file" accept=".jpg,.jpeg,.png,.gif,.webp,.avif,.svg" data-core-filepond data-core-filepond-store-as-file="true" data-core-filepond-instant-upload="false" data-core-filepond-multiple="false" data-core-filepond-max-files="1" data-core-filepond-max-file-size="<?php echo BG_UPLOAD_MAX_MB; ?>MB" data-core-filepond-accepted-file-types=".jpg,.jpeg,.png,.gif,.webp,.avif,.svg" data-core-filepond-expected-types="JPG, PNG, GIF, WEBP, AVIF o SVG" data-core-filepond-label-idle="Arrastra la imagen aquí o <span class='filepond--label-action'>explora tu equipo</span>" @change="pickCoverFile($event)">
            <p class="bg-hint">JPG, PNG, WEBP… máx. <?php echo BG_UPLOAD_MAX_MB; ?> MB. Se sube al guardar.</p>
            <?php echo $fieldError('cover_file'); ?>
            <img x-show="coverFile" x-cloak :src="coverFile" alt="Vista previa"
                 style="margin-top:10px;width:160px;height:100px;object-fit:cover;border-radius:8px;border:1px solid var(--bg-line);display:block">
            <?php if ($coverMode === 'file' && $coverUrl && !preg_match('#^https?://#i', $coverUrl)): ?>
            <img x-show="!coverFile" src="<?php echo s(bg_image_url($coverUrl)); ?>" alt="Imagen actual"
                 style="margin-top:10px;width:160px;height:100px;object-fit:cover;border-radius:8px;border:1px solid var(--bg-line);display:block">
            <?php endif; ?>
          </div>
          <button type="button" @click="save('<?php echo $isEdit ? 'keep' : 'draft'; ?>')" :disabled="saving" class="<?php echo s(ui_button_classes('primary', 'sm')); ?> w-full" style="margin-top:14px">
            <?php echo bg_ico('save'); ?> <span x-text="saving ? 'Guardando…' : 'Guardar imagen'">Guardar imagen</span></button>
          <p class="bg-hint" style="margin-top:6px">Guarda ya todo el post con la imagen elegida (URL o archivo subido), sin tener que subir a los botones de arriba.</p>
        </div>

        <!-- Galería adicional -->
        <div id="bg-guide-galeria-post" class="bg-card bg-card-bd">
          <p class="bg-h3" style="margin-bottom:12px;display:flex;align-items:center;gap:8px"><?php echo bg_ico('images'); ?> Galería adicional</p>
          <template x-for="(img, i) in gallery" :key="i">
            <div style="display:flex;align-items:center;gap:10px;margin-bottom:8px;padding:6px;border:1px solid var(--bg-line-soft);border-radius:9px">
              <img :src="imgSrc(img)" alt="" style="width:46px;height:46px;flex:none;object-fit:cover;border-radius:7px;background:#f1f5f9;border:1px solid var(--bg-line)" onerror="this.style.visibility='hidden'">
              <span class="bg-muted" style="flex:1;font-size:11.5px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap" x-text="shortName(img)" :title="img"></span>
              <?php echo $renderCoreAction(['label' => 'Quitar imagen', 'icon' => 'x', 'variant' => 'danger', 'size' => 'icon', 'attributes' => ['x-on:click' => 'removeImg(i)']]); ?>
            </div>
          </template>
          <div style="display:flex;align-items:center;gap:6px;margin-top:8px">
            <input type="text" x-model="newImg" @keydown.enter.prevent="addImg()" placeholder="URL de imagen…" class="<?php echo s(ui_field_classes('text')); ?>">
            <?php echo $renderCoreAction(['label' => 'Añadir', 'icon' => 'plus', 'variant' => 'primary', 'size' => 'compact', 'attributes' => ['x-on:click' => 'addImg()']]); ?>
          </div>
          <div style="margin-top:10px">
            <input id="nxbg-gallery-upload" type="file" accept=".jpg,.jpeg,.png,.gif,.webp,.avif,.svg" data-core-filepond data-core-filepond-store-as-file="true" data-core-filepond-instant-upload="false" data-core-filepond-multiple="false" data-core-filepond-max-files="1" data-core-filepond-max-file-size="<?php echo BG_UPLOAD_MAX_MB; ?>MB" data-core-filepond-accepted-file-types=".jpg,.jpeg,.png,.gif,.webp,.avif,.svg" data-core-filepond-expected-types="JPG, PNG, GIF, WEBP, AVIF o SVG" data-core-filepond-label-idle="Subir imagen o <span class='filepond--label-action'>explorar equipo</span>">
          </div>
        </div>

        <!-- Categoría y tags -->
        <div id="bg-guide-catytags" class="bg-card bg-card-bd">
          <p class="bg-h3" style="margin-bottom:12px;display:flex;align-items:center;gap:8px"><?php echo bg_ico('tags'); ?> Categoría y tags</p>
          <div class="bg-field" style="margin-top:0"><label for="nxbg-category-id" class="<?php echo s(ui_field_label_classes()); ?>">Categoría</label>
            <select id="nxbg-category-id" name="category_id" data-core-select="1" data-core-select-search="false" class="<?php echo s(ui_field_classes('select')); ?>">
              <option value="0">Sin categoría</option>
              <?php foreach ($cats as $c): ?>
              <option value="<?php echo (int)$c['id']; ?>" <?php echo $curCat === (int)$c['id'] ? 'selected' : ''; ?>><?php echo s((string)$c['name']); ?></option>
              <?php endforeach; ?>
            </select>
            <input id="nxbg-new-category" type="text" name="new_category" value="<?php echo s($val('new_category')); ?>" class="<?php echo s(ui_field_classes('text')); ?>" style="margin-top:8px" placeholder="…o crear categoría nueva">
          </div>
          <div class="bg-field"><label for="nxbg-new-tags" class="<?php echo s(ui_field_label_classes()); ?>">Tags</label>
            <?php if ($tags): ?>
            <div style="display:flex;flex-wrap:wrap;gap:6px;margin-bottom:8px">
              <?php foreach ($tags as $t): ?>
              <?php echo $renderCoreChoice(['name' => 'tag_ids[]', 'value' => (int)$t['id'], 'label' => (string)$t['name'], 'checked' => in_array((int)$t['id'], $tagIdsSel, true)]); ?>
              <?php endforeach; ?>
            </div>
            <?php endif; ?>
            <input id="nxbg-new-tags" type="text" name="new_tags" value="<?php echo s($val('new_tags')); ?>" class="<?php echo s(ui_field_classes('text')); ?>" placeholder="Nuevos tags separados por comas">
          </div>
        </div>
      </div>
    </div>

  </div></div>
</form>
<?php
/* Rotación del chevron del panel IA (sin depender de utilidades Tailwind) */
?>
<style>[data-module-root="blog"] span.is-open .bg-svg{transform:rotate(180deg);}[data-module-root="blog"] .bg-svg{transition:transform .2s;}</style>
<?php if (is_array($flash) && !empty($flash['msg'])): ?>
<script data-fragment-script="blog-post-form-2">window.dispatchEvent(new CustomEvent('cp-toast',{detail:{msg:<?php echo json_encode((string)$flash['msg'], JSON_UNESCAPED_UNICODE); ?>,type:<?php echo json_encode((string)($flash['type'] ?? 'info')); ?>}}));</script>
<?php endif; ?>

<script data-fragment-script="bg-guide-steps-post-form">
window.bgGuideSteps = window.bgGuideSteps || {};
window.bgGuideSteps.post_form = [
  { sel: null, title: '<?php echo $isEdit ? 'Editar post' : 'Nuevo post'; ?>', text: 'Guarda como borrador (oculto), prográmalo para una fecha o publícalo ya. Puedes cambiar de estado en cualquier momento.' },
  { sel: '#bg-guide-borrador', title: 'Guardar borrador', text: 'Guarda el post sin publicarlo: solo tú lo ves desde el listado de posts.' },
  { sel: '#bg-guide-programar', title: 'Programar', text: 'Elige fecha y hora: el post se publicará automáticamente en ese momento, sin que tengas que volver a entrar.' },
  { sel: '#bg-guide-publicar', title: 'Publicar ahora', text: 'Publica el post de inmediato, sea cual sea su estado actual: tiene prioridad sobre el selector de estado de la columna derecha.' },
  <?php if ($isEdit): ?>
  { sel: '#bg-guide-guardar', title: 'Guardar cambios', text: 'Guarda los cambios sin tocar el estado del post: si ya estaba publicado, sigue publicado; si estaba en borrador, sigue en borrador.' },
  <?php endif; ?>
  { sel: '#bg-guide-editor', title: 'Cuerpo del artículo', text: 'Editor con formato enriquecido (negrita, cursiva, títulos H2/H3, listas, enlaces e imágenes por URL).' },
  { sel: '#bg-guide-extracto', title: 'Extracto', text: 'Resumen corto que se muestra en la portada del blog. El botón «Generar con IA» lo redacta a partir del contenido. El interruptor «Mostrar en la web» decide si se publica o se queda solo guardado en el CRM.' },
  { sel: '#bg-guide-ia', title: 'Escribir el post con IA', text: 'Indica el tema, algunas ideas y el sector; opcionalmente pega URLs de blogs de la competencia para que la IA clone su estructura SEO y genere un borrador completo.' },
  { sel: '#bg-guide-analizar', title: 'Analizar estructura y SEO', text: 'Revisa al instante si el título, el extracto, la longitud, los encabezados, las imágenes y los hashtags están bien para posicionar, con una puntuación y consejos concretos.' },
  { sel: '#bg-guide-portada', title: 'Imagen destacada', text: 'Portada del post, por URL o subiendo un archivo (máx. <?php echo BG_UPLOAD_MAX_MB; ?> MB).' },
  { sel: '#bg-guide-galeria-post', title: 'Galería adicional', text: 'Añade más imágenes al post (por URL o subiendo archivos) para insertarlas dentro del contenido.' },
  { sel: '#bg-guide-catytags', title: 'Categoría y tags', text: 'Asigna una categoría existente (o crea una nueva sobre la marcha) y marca los tags que apliquen.' }
];
</script>
<?php echo bg_guide_engine_js(); ?>
