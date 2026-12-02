<?php
/**
 * Store Builder - Diseño visual (GrapesJS offline)
 */
require_once dirname(__DIR__) . '/lib/schema.php';
require_once dirname(__DIR__) . '/lib/default_template.php';
store_builder_ensure_schema($pdo);

$project = [];
$html = '';
$css = '';

try {
    $stmt = $pdo->prepare('SELECT content_json FROM mod_store_builder_sections WHERE section_key = ? LIMIT 1');
    $stmt->execute(['grapes_project']);
    $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    if ($row) {
        $decoded = json_decode((string) ($row['content_json'] ?? ''), true);
        if (is_array($decoded)) {
            $project = is_array($decoded['project'] ?? null) ? $decoded['project'] : [];
            $html = (string) ($decoded['html'] ?? '');
            $css = (string) ($decoded['css'] ?? '');
        }
    }
} catch (Throwable $e) {
    error_log('store_builder editor load: ' . $e->getMessage());
}

$liveUrl = app_public_url('tienda');
$defaultTemplate = store_builder_default_template();
?>
<div class="h-full min-h-[calc(100vh-90px)] flex flex-col bg-zinc-950">
    <div class="px-6 py-4 border-b border-white/10 bg-zinc-900/50 backdrop-blur-xl flex items-center justify-between gap-3 shadow-xs">
        <div class="flex items-center gap-4">
            <div class="w-10 h-10 rounded-xl bg-gradient-to-br from-indigo-500 to-purple-600 flex items-center justify-center shadow-inner">
                <i data-core-icon="paint-roller" class="w-3.5 h-3.5 text-white"></i>
            </div>
            <div>
                <p class="font-mono text-[10px] tracking-widest text-zinc-400 font-semibold uppercase">Studio Pro</p>
                <h1 class="text-xl font-bold text-white tracking-tight">Editor visual de tienda</h1>
            </div>
        </div>
        <div class="flex items-center gap-3">
            <a href="admin.php?view=store_builder_catalog" hx-get="router.php?view=store_builder_catalog" hx-target="#main-content" hx-push-url="admin.php?view=store_builder_catalog" class="h-9 px-4 rounded-lg border border-white/10 hover:border-white/20 bg-white/5 hover:bg-white/10 text-zinc-300 hover:text-white text-sm font-medium transition-all flex items-center gap-2">
                <i data-core-icon="package-open" class="w-4 h-4 opacity-70"></i> Catálogo
            </a>
            <a href="<?php echo s($liveUrl); ?>" target="_blank" rel="noopener" class="h-9 px-4 rounded-lg border border-white/10 hover:border-white/20 bg-white/5 hover:bg-white/10 text-zinc-300 hover:text-white text-sm font-medium transition-all flex items-center gap-2">
                <i data-core-icon="external-link" class="w-4 h-4 opacity-70"></i> Ver en vivo
            </a>
            <button id="sb-editor-save" type="button" class="h-9 px-5 rounded-lg bg-indigo-600 hover:bg-indigo-500 text-white text-sm font-medium shadow-[0_0_15px_rgba(79,70,229,0.3)] transition-all flex items-center gap-2">
                <i data-core-icon="save" class="w-4 h-4 opacity-90"></i> Guardar Diseño
            </button>
        </div>
    </div>
    <div class="flex-1 w-full bg-zinc-950 p-4 flex flex-col">
        <div class="flex-1 w-full rounded-2xl overflow-hidden border border-white/10 shadow-2xl bg-white relative">
            <div id="sb-grapes" class="sb-grapes-host absolute inset-0 w-full h-full"></div>
        </div>
    </div>
</div>

<style>
    /* GrapesJS Studio Pro overrides */
    .sb-grapes-host { width: 100%; height: 100%; }
    .sb-grapes-host .gjs-editor, .sb-grapes-host .gjs-cv-canvas { min-height: 100%; height: 100%; }
    
    /* GrapesJS UI Customization to match Studio Pro */
    .gjs-editor-cont { font-family: ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif !important; }
    .gjs-pn-panel { background-color: #18181b !important; border-color: #27272a !important; color: #e4e4e7 !important; }
    .gjs-pn-btn { color: #a1a1aa !important; }
    .gjs-pn-btn.gjs-pn-active { color: #fff !important; background-color: #27272a !important; box-shadow: none !important; }
    .gjs-pn-btn:hover { color: #fff !important; }
    .gjs-sm-sector .gjs-sm-title { background-color: #18181b !important; border-bottom: 1px solid #27272a !important; color: #e4e4e7 !important; }
    .gjs-block { background-color: #27272a !important; border: 1px solid #3f3f46 !important; border-radius: 8px !important; color: #e4e4e7 !important; box-shadow: none !important; transition: all 0.2s !important; }
    .gjs-block:hover { border-color: #6366f1 !important; transform: translateY(-2px); }
    .gjs-clm-tags .gjs-sm-title { background-color: #18181b !important; }
    .gjs-sm-property { background-color: #27272a !important; border-radius: 6px !important; margin-bottom: 4px !important; }
    .gjs-sm-property input, .gjs-sm-property select { background-color: #18181b !important; color: #fff !important; border: 1px solid #3f3f46 !important; border-radius: 4px !important; }
    .gjs-field { background-color: #18181b !important; border: 1px solid #3f3f46 !important; color: #fff !important; border-radius: 4px !important; }
    .gjs-clm-tag { background-color: #3f3f46 !important; color: #e4e4e7 !important; border-radius: 4px !important; border: none !important; }
    
    /* Toolbar */
    .gjs-toolbar { background-color: #18181b !important; border: 1px solid #3f3f46 !important; border-radius: 6px !important; box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06) !important; padding: 2px !important; }
    .gjs-toolbar-item { color: #e4e4e7 !important; transition: all 0.2s !important; }
    .gjs-toolbar-item:hover { color: #fff !important; background-color: #27272a !important; border-radius: 4px !important; }
</style>

<script>
(() => {
    const CSS_ID = 'sb-grapes-css-runtime';
    const JS_ID = 'sb-grapes-js-runtime';
    const ROOT_ID = 'sb-grapes';
    const safeToast = (msg, type) => {
        if (typeof window.crmToast === 'function') return window.crmToast(msg, type);
        if (typeof window.showToast === 'function') return window.showToast(msg, type);
    };
    const ensureCss = () => {
        let link = document.getElementById(CSS_ID);
        if (link) return Promise.resolve();
        link = document.createElement('link');
        link.id = CSS_ID;
        link.rel = 'stylesheet';
        link.href = <?php echo json_encode(app_path('assets/vendor/grapesjs/grapes.min.css?v=1'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
        document.head.appendChild(link);
        return Promise.resolve();
    };
    const ensureJs = () => {
        if (window.grapesjs) return Promise.resolve();
        return new Promise((resolve, reject) => {
            let script = document.getElementById(JS_ID);
            if (script) {
                script.addEventListener('load', () => resolve(), { once: true });
                script.addEventListener('error', () => reject(new Error('No se pudo cargar GrapesJS')), { once: true });
                return;
            }
            script = document.createElement('script');
            script.id = JS_ID;
            script.src = <?php echo json_encode(app_path('assets/vendor/grapesjs/grapes.min.js?v=1'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
            script.async = true;
            script.onload = () => resolve();
            script.onerror = () => reject(new Error('No se pudo cargar GrapesJS'));
            document.head.appendChild(script);
        });
    };
    const cleanupRuntimeAssets = () => {
        if (document.getElementById(ROOT_ID)) return;
        const css = document.getElementById(CSS_ID);
        if (css && css.parentNode) css.parentNode.removeChild(css);
        const js = document.getElementById(JS_ID);
        if (js && js.parentNode) js.parentNode.removeChild(js);
    };
    document.body.addEventListener('htmx:beforeSwap', cleanupRuntimeAssets);

    const savedProject = <?php echo json_encode($project, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
    const savedHtml = <?php echo json_encode($html, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
    const savedCss = <?php echo json_encode($css, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;

    const demoHtml = <?php echo json_encode((string) ($defaultTemplate['html'] ?? ''), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
    const demoCss = <?php echo json_encode((string) ($defaultTemplate['css'] ?? ''), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;

    const postJson = async (url, payload) => {
        const fd = new FormData();
        Object.keys(payload).forEach((k) => fd.append(k, payload[k]));
        const rsp = await fetch(url, { method: 'POST', credentials: 'same-origin', body: fd });
        const data = await rsp.json().catch(() => ({ ok: false, error: 'Respuesta inválida' }));
        if (!rsp.ok || !data.ok) throw new Error(data.error || 'Error al guardar');
        return data;
    };

    const boot = async () => {
        await ensureCss();
        await ensureJs();
        if (!window.grapesjs) throw new Error('GrapesJS no disponible');
        const editor = window.grapesjs.init({
            container: '#sb-grapes',
            height: '100%',
            fromElement: false,
            storageManager: false,
            noticeOnUnload: false,
            blockManager: {
                appendTo: '.gjs-blocks-c'
            }
        });

        const bm = editor.BlockManager;
        bm.add('sb-hero-pro', {
            label: 'Hero Pro',
            category: 'Call to Actions',
            content: `<section class="sb-section" style="padding:28px;border-radius:14px;background:#0f172a;color:#fff">
              <p class="sb-kicker">NUEVO</p><h2 style="margin:0;font-size:36px">Convierte visitas en pedidos</h2>
              <p style="color:#cbd5e1">Bloque hero con mensaje corto y CTA principal.</p>
              <div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:14px"><a class="sb-btn sb-btn-primary" href="#">Empezar</a><a class="sb-btn sb-btn-ghost" style="background:#fff" href="#">Ver demo</a></div>
            </section>`
        });
        bm.add('sb-logos-row', {
            label: 'Logos',
            category: 'Logos',
            content: `<section class="sb-section"><div class="sb-section-head"><h2>Confían en nosotros</h2></div><div style="display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:10px">
              <div style="height:56px;border:1px solid #e2e8f0;border-radius:10px;display:flex;align-items:center;justify-content:center;color:#64748b">Logo 1</div>
              <div style="height:56px;border:1px solid #e2e8f0;border-radius:10px;display:flex;align-items:center;justify-content:center;color:#64748b">Logo 2</div>
              <div style="height:56px;border:1px solid #e2e8f0;border-radius:10px;display:flex;align-items:center;justify-content:center;color:#64748b">Logo 3</div>
              <div style="height:56px;border:1px solid #e2e8f0;border-radius:10px;display:flex;align-items:center;justify-content:center;color:#64748b">Logo 4</div>
              <div style="height:56px;border:1px solid #e2e8f0;border-radius:10px;display:flex;align-items:center;justify-content:center;color:#64748b">Logo 5</div>
            </div></section>`
        });
        bm.add('sb-features-3', {
            label: 'Features 3',
            category: 'Features',
            content: `<section class="sb-section"><div class="sb-section-head"><h2>Ventajas clave</h2></div>
              <div style="display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px">
                <article style="border:1px solid #e2e8f0;border-radius:12px;padding:14px"><strong>Entrega rápida</strong><p style="margin:8px 0 0;color:#64748b">Preparación y envío en 24/48h.</p></article>
                <article style="border:1px solid #e2e8f0;border-radius:12px;padding:14px"><strong>Pago seguro</strong><p style="margin:8px 0 0;color:#64748b">Checkout robusto con múltiples métodos.</p></article>
                <article style="border:1px solid #e2e8f0;border-radius:12px;padding:14px"><strong>Soporte experto</strong><p style="margin:8px 0 0;color:#64748b">Atención comercial y técnica.</p></article>
              </div></section>`
        });
        bm.add('sb-testimonials', {
            label: 'Testimonials',
            category: 'Testimonials',
            content: `<section class="sb-section"><div class="sb-section-head"><h2>Opiniones</h2></div>
              <div style="display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px">
                <blockquote style="margin:0;border:1px solid #e2e8f0;border-radius:12px;padding:14px"><p style="margin:0">“Configuramos la tienda en una tarde.”</p><footer style="margin-top:8px;color:#64748b">Laura, Retail</footer></blockquote>
                <blockquote style="margin:0;border:1px solid #e2e8f0;border-radius:12px;padding:14px"><p style="margin:0">“Diseño limpio y catálogo fácil.”</p><footer style="margin-top:8px;color:#64748b">Carlos, eCommerce</footer></blockquote>
                <blockquote style="margin:0;border:1px solid #e2e8f0;border-radius:12px;padding:14px"><p style="margin:0">“Mejor conversión desde el primer mes.”</p><footer style="margin-top:8px;color:#64748b">Marta, B2C</footer></blockquote>
              </div></section>`
        });
        bm.add('sb-faqs', {
            label: 'FAQs',
            category: 'FAQs',
            content: `<section class="sb-section"><div class="sb-section-head"><h2>Preguntas frecuentes</h2></div>
              <div style="display:grid;gap:10px">
                <details open style="border:1px solid #e2e8f0;border-radius:10px;padding:10px"><summary style="cursor:pointer;font-weight:600">¿Puedo editar toda la portada?</summary><p style="margin:8px 0 0;color:#64748b">Sí, con bloques drag and drop.</p></details>
                <details style="border:1px solid #e2e8f0;border-radius:10px;padding:10px"><summary style="cursor:pointer;font-weight:600">¿El catálogo se actualiza en vivo?</summary><p style="margin:8px 0 0;color:#64748b">Sí, desde la vista de catálogo del módulo.</p></details>
              </div></section>`
        });
        bm.add('sb-pricing', {
            label: 'Pricing',
            category: 'Pricing',
            content: `<section class="sb-section"><div class="sb-section-head"><h2>Planes</h2></div>
              <div style="display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px">
                <article style="border:1px solid #e2e8f0;border-radius:12px;padding:14px"><strong>Starter</strong><p style="font-size:30px;margin:8px 0">19€</p><a class="sb-btn sb-btn-ghost" href="#">Elegir</a></article>
                <article style="border:2px solid #2563eb;border-radius:12px;padding:14px"><strong>Pro</strong><p style="font-size:30px;margin:8px 0">49€</p><a class="sb-btn sb-btn-primary" href="#">Elegir</a></article>
                <article style="border:1px solid #e2e8f0;border-radius:12px;padding:14px"><strong>Scale</strong><p style="font-size:30px;margin:8px 0">99€</p><a class="sb-btn sb-btn-ghost" href="#">Elegir</a></article>
              </div></section>`
        });
        bm.add('sb-footer-pro', {
            label: 'Footer',
            category: 'Footers',
            content: `<footer style="margin-top:16px;background:#0f172a;color:#cbd5e1;border-radius:12px;padding:22px">
              <div style="display:flex;justify-content:space-between;gap:14px;flex-wrap:wrap">
                <div><strong style="color:#fff">NEX STORE</strong><p style="margin:8px 0 0">Comercio moderno para equipos ágiles.</p></div>
                <div style="display:flex;gap:12px;align-items:center"><a href="#" style="color:#cbd5e1;text-decoration:none">Privacidad</a><a href="#" style="color:#cbd5e1;text-decoration:none">Términos</a><a href="#" style="color:#cbd5e1;text-decoration:none">Contacto</a></div>
              </div>
            </footer>`
        });
        if (savedProject && Object.keys(savedProject).length > 0) {
            editor.loadProjectData(savedProject);
        } else if ((savedHtml || '').trim() !== '') {
            editor.setComponents(savedHtml);
            editor.setStyle(savedCss || '');
        } else {
            editor.setComponents(demoHtml);
            editor.setStyle(demoCss);
        }
        const saveBtn = document.getElementById('sb-editor-save');
        if (saveBtn) {
            saveBtn.addEventListener('click', async () => {
                saveBtn.disabled = true;
                try {
                    await postJson('router.php?view=store_builder_design&action=save_project', {
                        project_json: JSON.stringify(editor.getProjectData()),
                        html: editor.getHtml(),
                        css: editor.getCss()
                    });
                    safeToast('Diseño guardado', 'success');
                } catch (e) {
                    safeToast((e && e.message) ? e.message : 'No se pudo guardar', 'error');
                } finally {
                    saveBtn.disabled = false;
                }
            });
        }
    };

    boot().catch((e) => safeToast((e && e.message) ? e.message : 'No se pudo iniciar Store Builder', 'error'));
})();
</script>
