<?php
/** @var PDO $pdo */
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../../../helpers.php';
require_once __DIR__ . '/../lib/template_store.php';

$editId = (int) ($_GET['id'] ?? 0);
$landingEdit = null;
if ($editId > 0) {
    $stmtEdit = $pdo->prepare('SELECT * FROM mod_landing_builder_pages WHERE id = ? LIMIT 1');
    $stmtEdit->execute([$editId]);
    $landingEdit = $stmtEdit->fetch(PDO::FETCH_ASSOC) ?: null;
}

$defaults = [
    'id' => 0, 'name' => '', 'slug' => '', 'template_key' => 'template_clean_01.html',
    'status' => 'draft', 'logo_url' => '', 'hero_title' => 'Título impactante',
    'hero_subtitle' => 'Subtítulo que convence al cliente', 'hero_image_url' => '',
    'cta_button_text' => 'Quiero información', 'footer_text' => '© ' . date('Y') . ' Mi Empresa',
    'blocks_json' => "[]",
];

$form = $defaults;
if (is_array($landingEdit)) {
    foreach ($defaults as $key => $value) {
        $form[$key] = array_key_exists($key, $landingEdit) ? (string) $landingEdit[$key] : $value;
    }
}

$projectRoot = dirname(__DIR__, 3);
landing_builder_ensure_templates_seeded($projectRoot);
$templates = landing_builder_list_templates($projectRoot);
?>

<div data-module-root="landing_builder" class="lb-builder-container">
    <style>
        [data-module-root="landing_builder"].lb-builder-container {
            display: flex;
            height: calc(100vh - 120px);
            background: #f1f5f9;
            margin: -20px;
            overflow: hidden;
            font-family: 'Inter', sans-serif;
        }

        /* Sidebar Izquierda: Controles */
        [data-module-root="landing_builder"] .lb-sidebar {
            width: 380px;
            background: #fff;
            border-right: 1px solid #e2e8f0;
            display: flex;
            flex-direction: column;
            box-shadow: 4px 0 10px rgba(0,0,0,0.03);
            z-index: 20;
        }

        [data-module-root="landing_builder"] .lb-sidebar-header {
            padding: 20px;
            border-bottom: 1px solid #e2e8f0;
            background: #fff;
        }

        [data-module-root="landing_builder"] .lb-sidebar-content {
            flex-grow: 1;
            overflow-y: auto;
            padding: 20px;
        }

        /* Área Central: Preview */
        [data-module-root="landing_builder"] .lb-main {
            flex-grow: 1;
            display: flex;
            flex-direction: column;
            padding: 20px;
            position: relative;
        }

        [data-module-root="landing_builder"] .lb-preview-frame {
            flex-grow: 1;
            background: #fff;
            border-radius: 12px;
            box-shadow: 0 10px 25px rgba(0,0,0,0.05);
            border: 1px solid #e2e8f0;
            overflow: hidden;
        }

        [data-module-root="landing_builder"] iframe {
            width: 100%;
            height: 100%;
            border: none;
        }

        /* Componentes Drag & Drop */
        [data-module-root="landing_builder"] .lb-block-item {
            padding: 12px;
            background: #f8fafc;
            border: 1px dashed #cbd5e1;
            border-radius: 8px;
            margin-bottom: 10px;
            cursor: grab;
            font-size: 13px;
            display: flex;
            align-items: center;
            gap: 10px;
            transition: all 0.2s;
        }
        [data-module-root="landing_builder"] .lb-block-item:hover {
            border-color: #3b82f6;
            background: #eff6ff;
        }

        [data-module-root="landing_builder"] .lb-field-group {
            margin-bottom: 15px;
        }

        [data-module-root="landing_builder"] .lb-label {
            display: block;
            font-size: 11px;
            font-weight: 700;
            color: #64748b;
            text-transform: uppercase;
            margin-bottom: 6px;
        }

        [data-module-root="landing_builder"] .lb-input {
            width: 100%;
            padding: 10px 12px;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            font-size: 14px;
            color: #1e293b;
            transition: border-color 0.2s;
        }
        [data-module-root="landing_builder"] .lb-input:focus {
            border-color: #3b82f6;
            outline: none;
        }

        [data-module-root="landing_builder"] .lb-toolbar {
            height: 60px;
            background: #fff;
            border-bottom: 1px solid #e2e8f0;
            display: flex;
            align-items: center;
            padding: 0 20px;
            justify-content: space-between;
        }
    </style>

    <aside class="lb-sidebar">
        <div class="lb-sidebar-header">
            <h2 class="text-lg font-bold text-slate-800">Landing Editor</h2>
            <p class="text-xs text-slate-500">Diseña y personaliza tu página pública.</p>
        </div>

        <div class="lb-sidebar-content">
            <form id="lb-main-form" hx-post="router.php?view=landing_builder_panel&action=save_landing" hx-target="#main-content">
                <input type="hidden" name="id" value="<?php echo (int) $form['id']; ?>">
                
                <div class="lb-field-group">
                    <span class="lb-label">Nombre del proyecto</span>
                    <input type="text" name="name" value="<?php echo s($form['name']); ?>" class="lb-input" placeholder="Campaña Verano">
                </div>

                <div class="lb-field-group">
                    <span class="lb-label">Slug (URL)</span>
                    <input type="text" name="slug" value="<?php echo s($form['slug']); ?>" class="lb-input" placeholder="oferta-especial">
                </div>

                <div class="lb-field-group">
                    <span class="lb-label">Plantilla Base</span>
                    <select name="template_key" id="lb-template-select" class="lb-input">
                        <?php foreach ($templates as $tpl): ?>
                            <option value="<?php echo s($tpl['key']); ?>" <?php echo ($form['template_key'] === $tpl['key']) ? 'selected' : ''; ?>><?php echo s($tpl['label']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <hr class="my-6 border-slate-100">

                <h3 class="lb-label mb-4 text-slate-900">Contenido Hero</h3>
                
                <div class="lb-field-group">
                    <span class="lb-label">Título Principal</span>
                    <input type="text" name="hero_title" data-placeholder="hero_title" value="<?php echo s($form['hero_title']); ?>" class="lb-input lb-live">
                </div>

                <div class="lb-field-group">
                    <span class="lb-label">Subtítulo</span>
                    <textarea name="hero_subtitle" data-placeholder="hero_subtitle" rows="3" class="lb-input lb-live"><?php echo s($form['hero_subtitle']); ?></textarea>
                </div>

                <div class="lb-field-group">
                    <span class="lb-label">Imagen Hero (URL)</span>
                    <input type="text" name="hero_image_url" data-placeholder="hero_image_url" value="<?php echo s($form['hero_image_url']); ?>" class="lb-input lb-live">
                </div>

                <div class="lb-field-group">
                    <span class="lb-label">Texto Botón</span>
                    <input type="text" name="cta_button_text" data-placeholder="cta_button_text" value="<?php echo s($form['cta_button_text']); ?>" class="lb-input lb-live">
                </div>

                <hr class="my-6 border-slate-100">

                <h3 class="lb-label mb-4 text-slate-900">Bloques Extra (Drag & Drop)</h3>
                <div class="lb-block-item" draggable="true" data-type="text">
                    <span>📝</span> Bloque de Texto
                </div>
                <div class="lb-block-item" draggable="true" data-type="image">
                    <span>🖼️</span> Imagen Destacada
                </div>
                <div class="lb-block-item" draggable="true" data-type="features">
                    <span>✨</span> Lista de Características
                </div>

                <div class="mt-8 flex gap-2">
                    <button type="submit" class="flex-1 bg-blue-600 text-white py-3 rounded-lg font-bold text-sm hover:bg-blue-700 transition-colors">Guardar Landing</button>
                </div>
            </form>
        </div>
    </aside>

    <main class="lb-main">
        <div class="lb-toolbar rounded-t-xl">
            <div class="flex gap-4 items-center">
                <div class="flex bg-slate-100 rounded-lg p-1">
                    <button class="px-3 py-1 text-xs font-bold bg-white rounded shadow-xs">Escritorio</button>
                    <button class="px-3 py-1 text-xs font-bold text-slate-500">Móvil</button>
                </div>
                <span class="text-xs text-slate-400">Preview en tiempo real</span>
            </div>
            <button class="text-xs font-bold text-blue-600 hover:underline" hx-get="router.php?view=landing_builder_panel" hx-target="#main-content">Volver al listado</button>
        </div>
        <div class="lb-preview-frame" id="lb-preview-container">
            <iframe id="lb-iframe"></iframe>
        </div>
    </main>

    <script>
        (() => {
            const iframe = document.getElementById('lb-iframe');
            const form = document.getElementById('lb-main-form');
            const templateSelect = document.getElementById('lb-template-select');
            
            let templateHtml = '';
            const FALLBACKS = {
                hero_title: 'Titulo impactante',
                hero_subtitle: 'Subtitulo que convence al cliente',
                cta_button_text: 'Quiero informacion',
                footer_text: `© ${new Date().getFullYear()} Mi Empresa`,
                logo_url: 'https://dummyimage.com/320x90/0f172a/ffffff&text=TU+LOGO',
                hero_image_url: 'https://dummyimage.com/1280x720/e2e8f0/334155&text=Imagen+Hero'
            };

            const getFieldValue = (name) => {
                const el = form.querySelector(`[name="${name}"]`);
                if (!el) return '';
                return String(el.value || '').trim();
            };

            const loadTemplate = async () => {
                const tplKey = templateSelect.value;
                if(!tplKey) return;
                
                try {
                    // Usamos el endpoint de acción que es más probable que devuelva JSON puro sin layout
                    const response = await fetch(`router.php?view=landing_builder_panel&action=get_template&key=${encodeURIComponent(tplKey)}`, {
                        headers: { 'X-Requested-With': 'XMLHttpRequest' }
                    });
                    const text = await response.text();
                    
                    try {
                        const data = JSON.parse(text);
                        if(data.ok) {
                            templateHtml = data.html;
                            updatePreview();
                        } else {
                            console.error("Error API:", data.error);
                        }
                    } catch(jsonErr) {
                        console.error("Error parseando JSON. La respuesta sigue siendo HTML. Respuesta recibida:", text);
                    }
                } catch(e) {
                    console.error("Error de red/fetch", e);
                }
            };

            const updatePreview = () => {
                let html = templateHtml;
                const replacements = {
                    hero_title: getFieldValue('hero_title') || FALLBACKS.hero_title,
                    hero_subtitle: getFieldValue('hero_subtitle') || FALLBACKS.hero_subtitle,
                    cta_button_text: getFieldValue('cta_button_text') || FALLBACKS.cta_button_text,
                    footer_text: getFieldValue('footer_text') || FALLBACKS.footer_text,
                    logo_url: getFieldValue('logo_url') || FALLBACKS.logo_url,
                    hero_image_url: getFieldValue('hero_image_url') || FALLBACKS.hero_image_url
                };

                Object.entries(replacements).forEach(([key, value]) => {
                    html = html.split(`{{${key}}}`).join(value);
                });

                // Placeholder para el formulario
                const formHtml = `<div style="padding:20px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;text-align:left;">
                    <div style="margin-bottom:10px;"><label style="display:block;font-size:12px;font-weight:700;">Nombre</label><input type="text" style="width:100%;padding:8px;border:1px solid #ddd;border-radius:4px;"></div>
                    <div style="margin-bottom:10px;"><label style="display:block;font-size:12px;font-weight:700;">Email</label><input type="email" style="width:100%;padding:8px;border:1px solid #ddd;border-radius:4px;"></div>
                    <button style="width:100%;padding:10px;background:#2563eb;color:#fff;border:none;border-radius:4px;font-weight:700;">Enviar</button>
                </div>`;
                html = html.split('{{lead_form}}').join(formHtml);
                html = html.replace(/\{\{[a-zA-Z0-9_]+\}\}/g, '');

                const doc = iframe.contentWindow.document;
                doc.open();
                doc.write(html);
                doc.close();

                // Aplicar imagen hero si existe
                const heroImg = form.querySelector('[name="hero_image_url"]').value;
                if(heroImg) {
                    const imgEl = doc.getElementById('hero_image_url');
                    if(imgEl) imgEl.style.backgroundImage = `url('${heroImg}')`;
                }
            };

            form.addEventListener('input', (e) => {
                if (e.target.classList.contains('lb-live')) updatePreview();
            });

            templateSelect.addEventListener('change', loadTemplate);

            // Drag and Drop Logic
            document.querySelectorAll('.lb-block-item').forEach(item => {
                item.addEventListener('dragstart', (e) => {
                    e.dataTransfer.setData('blockType', item.dataset.type);
                });
            });

            // El iframe debe estar preparado para recibir el drop
            iframe.onload = () => {
                const doc = iframe.contentWindow.document;
                doc.addEventListener('dragover', (e) => e.preventDefault());
                doc.addEventListener('drop', (e) => {
                    e.preventDefault();
                    const type = e.dataTransfer.getData('blockType');
                    const div = doc.createElement('div');
                    div.style.padding = '20px';
                    div.style.border = '2px dashed #3b82f6';
                    div.style.marginTop = '20px';
                    div.style.borderRadius = '8px';
                    div.innerHTML = `<strong>Nuevo bloque: ${type}</strong><br>Añadido vía Drag & Drop`;
                    doc.body.appendChild(div);
                    alert('Bloque ' + type + ' añadido visualmente.');
                });
            };

            loadTemplate();
        })();
    </script>
</div>
