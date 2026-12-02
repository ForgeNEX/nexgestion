<?php
/**
 * BLOG · Vista blog_design: tema (colores/fuentes heredados de la web destino
 * o manuales) + estructura del blog (layout_json 100% editable) + bloques
 * personalizados de cabecera/pie. Columna derecha: preview en vivo.
 */
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/ui.php';

// Sin esquema (módulo no instalado) mostramos aviso, nunca un 500 opaco.
if (!bg_ensure_schema($GLOBALS['pdo'] ?? null)) { echo bg_schema_notice(); return; }

$flash  = $module_action_result ?? null;
$blogId = (int)($_GET['blog_id'] ?? 0);
$blog   = $blogId > 0 ? bg_blog($blogId) : null;

/** @var PDO $pdo */

if (!$blog):
  bg_ui_css(); ?>
<div data-module-root="blog"><div class="bg-wrap"><div class="bg-shell">
  <div class="bg-card bg-card-pad" style="max-width:520px">
    <p class="bg-h2" style="display:flex;align-items:center;gap:8px;color:var(--bg-warn)"><?php echo bg_ico('alert-triangle'); ?> Falta el blog</p>
    <p class="bg-sub">Esta vista necesita un blog (<code>&blog_id=N</code>).</p>
    <?php echo $renderCoreAction(['element' => 'a', 'href' => 'router.php?view=blog_panel', 'label' => 'Volver a Blogs', 'icon' => 'arrow-left', 'variant' => 'primary', 'attributes' => ['hx-get' => 'router.php?view=blog_panel', 'hx-target' => '#main-content', 'hx-swap' => 'innerHTML', 'hx-push-url' => 'true']]); ?>
  </div>
</div></div></div>
<?php return; endif;

$theme   = bg_theme($blog);
$layout  = bg_layout($blog);
$preview = bg_direct_link($blog);
$saved   = !empty($_GET['saved']);

$shareChannels = [
    'whatsapp' => 'WhatsApp',
    'facebook' => 'Facebook',
    'twitter'  => 'X / Twitter',
    'email'    => 'Email',
    'copy'     => 'Copiar enlace',
];
$showFields = [
    'show_cover_header'   => 'Cabecera de portada (título + subtítulo)',
    'show_categories_nav' => 'Navegación por categorías',
    'show_excerpt'        => 'Extracto en las tarjetas',
    'show_hashtags'       => 'Hashtags',
    'show_author'         => 'Autor',
    'show_date'           => 'Fecha de publicación',
    'show_likes'          => 'Botón de like (corazón)',
    'show_share'          => 'Botones de compartir',
    'show_views'          => 'Contador de vistas',
];
$colorFields = [
    'primary'   => 'Color principal',
    'secondary' => 'Secundario',
    'bg'        => 'Fondo',
    'surface'   => 'Tarjetas',
    'text'      => 'Texto',
    'muted'     => 'Texto suave',
];

// Tabs de navegación dentro del blog
$tabs = [
    ['blog_posts',      'Posts',              'file-text'],
    ['blog_taxonomia',  'Categorías y tags',  'tags'],
    ['blog_stats',      'Estadísticas',       'bar-chart-3'],
];

$renderCoreAction = static function (array $definition): string {
    $coreAction = $definition;
    ob_start();
    include dirname(__DIR__, 3) . '/views/partials/core_action.php';
    return (string) ob_get_clean();
};

bg_ui_css();
?>
<div id="nxbg-design" data-module-root="blog" hx-history="false">
  <div class="bg-wrap"><div class="bg-shell">

    <!-- Migas + cabecera -->
    <div>
      <?php echo $renderCoreAction(['element' => 'a', 'href' => 'router.php?view=blog_panel', 'label' => 'Mis blogs', 'icon' => 'arrow-left', 'variant' => 'ghost', 'size' => 'compact', 'attributes' => ['hx-get' => 'router.php?view=blog_panel', 'hx-target' => '#main-content', 'hx-swap' => 'innerHTML', 'hx-push-url' => 'true']]); ?>
      <?php
      ob_start(); ?>
        <?php echo $renderCoreAction(['element' => 'a', 'href' => (string) $preview, 'label' => 'Abrir vista pública', 'icon' => 'external-link', 'variant' => 'secondary', 'attributes' => ['hx-boost' => 'false', 'target' => '_blank', 'rel' => 'noopener']]); ?>
        <?php echo bg_guide_button('design'); ?>
      <?php $headActions = ob_get_clean();
      echo bg_page_head(s((string)$blog['name']), 'Diseño y estructura', '', $headActions);
      ?>
      <p class="bg-sub" style="display:flex;align-items:center;gap:6px;color:var(--bg-warn)">
        <?php echo bg_ico('zap'); ?> Los cambios se publican al instante en la web donde esté embebido el blog.
      </p>
    </div>

    <?php if ((string)$blog['status'] !== 'active'): ?>
    <div class="bg-note" style="align-items:center;color:var(--bg-danger);background:var(--bg-danger-soft);border-color:var(--bg-danger-line)">
      <?php echo bg_ico('alert-triangle'); ?>
      <span style="flex:1">Este blog está <strong>INACTIVO</strong>: la vista pública y el embed muestran «Blog no encontrado».</span>
      <?php echo $renderCoreAction(['label' => 'Activar blog', 'size' => 'compact', 'attributes' => ['id' => 'nxbg-activate-blog', 'data-id' => (int) $blog['id'], 'data-name' => (string) $blog['name'], 'data-site' => (string) $blog['site_url'], 'data-desc' => (string) $blog['description']]]); ?>
    </div>
    <?php endif; ?>

    <!-- Tabs -->
    <div class="bg-tabs" id="bg-guide-tabs">
      <?php foreach ($tabs as [$tv, $tl, $ti]): $act = $tv === 'blog_design'; ?>
      <a href="router.php?view=<?php echo $tv; ?>&blog_id=<?php echo $blogId; ?>"
         hx-get="router.php?view=<?php echo $tv; ?>&blog_id=<?php echo $blogId; ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
         class="bg-tab <?php echo $act ? 'is-active' : ''; ?>"><?php echo bg_ico($ti); ?> <?php echo s($tl); ?></a>
      <?php endforeach; ?>
    </div>

    <?php if ($saved): ?>
    <script data-fragment-script="blog-design-1">window.dispatchEvent(new CustomEvent('cp-toast',{detail:{msg:'Diseño y estructura guardados. Los cambios ya están publicados.',type:'success'}}));</script>
    <?php endif; ?>

    <div class="nxbg-design-grid">

      <!-- ── Columna izquierda: formulario ─────────────────────────────────── -->
      <?php /* Guardado por fetch directo a blog/api (el POST htmx lo abortaba el
               shell del core y los colores nunca se guardaban). */ ?>
      <form method="POST" action="#" onsubmit="return false"
            data-api-save="<?php echo s(bg_api_action_url('blog_design_save')); ?>"
            data-api-theme="<?php echo s(bg_api_action_url('blog_fetch_theme')); ?>"
            data-api-upload="<?php echo s(bg_api_action_url('blog_upload_image')); ?>"
            data-api-blogsave="<?php echo s(bg_api_action_url('blog_save')); ?>"
            id="nxbg-design-form" class="bg-stack">
        <input type="hidden" name="blog_id" value="<?php echo $blogId; ?>">

        <!-- TEMA -->
        <div id="bg-guide-tema" class="bg-card" x-data="{ mode: '<?php echo s($theme['mode'] === 'manual' ? 'manual' : 'auto'); ?>', bgType: '<?php echo s(in_array($theme['bg_type'], ['color','gradient','image'], true) ? $theme['bg_type'] : 'color'); ?>' }">
          <div class="bg-card-hd"><h2 class="bg-h2" style="display:flex;align-items:center;gap:8px"><?php echo bg_ico('paintbrush'); ?> Tema visual</h2></div>
          <div class="bg-card-bd">

            <div class="bg-grid-2" style="margin-bottom:16px">
              <?php $coreFormChoice = ['type' => 'radio', 'name' => 'theme_mode', 'id' => 'nxbg-theme-mode-auto', 'value' => 'auto', 'label' => 'Automático', 'description' => 'Hereda colores y fuentes de la web destino', 'checked' => $theme['mode'] !== 'manual', 'variant' => 'card', 'attributes' => ['x-model' => 'mode']]; include dirname(__DIR__, 3) . '/views/partials/core_form_choice.php'; ?>
              <?php $coreFormChoice = ['type' => 'radio', 'name' => 'theme_mode', 'id' => 'nxbg-theme-mode-manual', 'value' => 'manual', 'label' => 'Manual', 'description' => 'Define tú los colores y tipografías', 'checked' => $theme['mode'] === 'manual', 'variant' => 'card', 'attributes' => ['x-model' => 'mode']]; include dirname(__DIR__, 3) . '/views/partials/core_form_choice.php'; ?>
            </div>

            <div x-show="mode==='auto'" style="margin-bottom:16px">
              <?php if ((string)$blog['site_url'] !== ''): ?>
              <?php echo $renderCoreAction(['label' => 'Analizar web destino', 'icon' => 'wand-2', 'variant' => 'primary', 'attributes' => ['id' => 'nxbg-fetch-theme']]); ?>
              <p class="bg-hint" style="margin-top:8px">
                <?php echo s(preg_replace('#^https?://#', '', (string)$blog['site_url'])); ?>
                <?php if ($theme['fetched_at']): ?> · analizada el <?php echo s(bg_fmt_date($theme['fetched_at'])); ?><?php endif; ?>
              </p>
              <?php else: ?>
              <div class="bg-note"><?php echo bg_ico('alert-triangle'); ?> Este blog no tiene URL de web destino: añádela en Blogs → Editar para poder analizarla.</div>
              <?php endif; ?>
            </div>

            <p class="bg-label">Colores</p>
            <div class="nxbg-colors" style="margin-bottom:16px">
              <?php foreach ($colorFields as $ck => $cl): ?>
              <div class="bg-field" style="margin-top:0">
                <label for="nxbg-th-<?php echo s($ck); ?>" class="<?php echo s(ui_field_label_classes('sm')); ?>"><?php echo s($cl); ?></label>
                <span style="display:flex;align-items:center;gap:8px">
                  <input type="color" value="<?php echo s((string)$theme[$ck]); ?>" aria-label="Selector de <?php echo s($cl); ?>" class="<?php echo s(ui_field_classes('color', 'sm', 'auto')); ?>"
                         data-bg-color-for="nxbg-th-<?php echo s($ck); ?>"
                         style="width:34px;height:34px;border-radius:8px;flex:none">
                  <input type="text" name="theme_<?php echo s($ck); ?>" id="nxbg-th-<?php echo s($ck); ?>"
                         value="<?php echo s((string)$theme[$ck]); ?>" maxlength="9" class="<?php echo s(ui_field_classes('text', 'sm', 'auto', 'mono')); ?>">
                </span>
              </div>
              <?php endforeach; ?>
            </div>

            <!-- ── Fondo de página: sólido / degradado / imagen ─────────────── -->
            <p class="bg-label">Fondo de página</p>
            <input type="hidden" name="theme_bg_type" :value="bgType">
            <div class="ui-selectable-track inline-flex items-center gap-1 rounded-md p-1" role="group" aria-label="Tipo de fondo de página" style="margin-bottom:12px">
              <?php foreach (['color' => ['Color sólido', 'palette'], 'gradient' => ['Degradado', 'blocks'], 'image' => ['Imagen', 'image']] as $value => [$label, $icon]): ?>
              <button type="button" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?> <?php echo s(ui_selectable_classes('segment')); ?>" @click="bgType='<?php echo s($value); ?>'" x-bind:aria-pressed="bgType==='<?php echo s($value); ?>'" aria-pressed="<?php echo (in_array($theme['bg_type'], ['color', 'gradient', 'image'], true) ? $theme['bg_type'] : 'color') === $value ? 'true' : 'false'; ?>"><i data-core-icon="<?php echo s($icon); ?>" aria-hidden="true"></i><?php echo s($label); ?></button>
              <?php endforeach; ?>
            </div>

            <div x-show="bgType==='gradient'" x-cloak style="margin-bottom:14px;padding:14px;border:1px solid var(--bg-line-soft);border-radius:10px">
              <div class="bg-grid-2">
                <div class="bg-field" style="margin-top:0">
                  <label for="nxbg-th-bg2" class="<?php echo s(ui_field_label_classes('sm')); ?>">Segundo color (el «Fondo» de arriba es el inicio)</label>
                  <span style="display:flex;align-items:center;gap:8px">
                    <input type="color" value="<?php echo s((string)($theme['bg_color2'] ?: $theme['bg'])); ?>" data-bg-color-for="nxbg-th-bg2" aria-label="Selector de segundo color de fondo" class="<?php echo s(ui_field_classes('color', 'sm', 'auto')); ?>"
                           style="width:34px;height:34px;border-radius:8px;flex:none">
                    <input type="text" name="theme_bg_color2" id="nxbg-th-bg2" value="<?php echo s((string)$theme['bg_color2']); ?>" maxlength="9" class="<?php echo s(ui_field_classes('text', 'sm', 'auto', 'mono')); ?>" placeholder="#000000">
                  </span>
                </div>
                <div class="bg-field" style="margin-top:0"><label for="nxbg-grad-dir" class="<?php echo s(ui_field_label_classes()); ?>">Dirección</label>
                  <select id="nxbg-grad-dir" name="theme_bg_grad_dir" data-core-select="1" class="<?php echo s(ui_field_classes('select')); ?>">
                    <?php foreach (['135deg' => '↘ Diagonal', '180deg' => '↓ Vertical', '90deg' => '→ Horizontal', '45deg' => '↗ Diagonal inversa', 'radial' => '◎ Radial (foco)'] as $dv => $dl): ?>
                    <option value="<?php echo $dv; ?>" <?php echo (string)$theme['bg_grad_dir'] === $dv ? 'selected' : ''; ?>><?php echo $dl; ?></option>
                    <?php endforeach; ?>
                  </select></div>
              </div>
            </div>

            <div x-show="bgType==='image'" x-cloak style="margin-bottom:14px;padding:14px;border:1px solid var(--bg-line-soft);border-radius:10px">
              <div class="bg-field" style="margin-top:0"><label for="nxbg-bg-img" class="<?php echo s(ui_field_label_classes()); ?>">Imagen de fondo (URL o sube un archivo)</label>
                <div class="bg-row" style="gap:8px;flex-wrap:nowrap">
                  <input type="text" name="theme_bg_image" id="nxbg-bg-img" value="<?php echo s((string)$theme['bg_image']); ?>" class="<?php echo s(ui_field_classes('text', 'md', 'block')); ?>" placeholder="https://…/fondo.jpg">
                  <input type="file" id="nxbg-bg-upload" accept=".jpg,.jpeg,.png,.gif,.webp,.avif,.svg" data-core-filepond data-core-filepond-store-as-file="false" data-core-filepond-instant-upload="false" data-core-filepond-multiple="false" data-core-filepond-max-files="1" data-core-filepond-max-file-size="25MB" data-core-filepond-accepted-file-types=".jpg,.jpeg,.png,.gif,.webp,.avif,.svg" data-core-filepond-expected-types="JPG, PNG, GIF, WEBP, AVIF o SVG" data-core-filepond-label-idle="Subir fondo">
                </div>
                <?php if ((string)$theme['bg_image'] !== ''): ?>
                <img src="<?php echo s(bg_image_url((string)$theme['bg_image'])); ?>" alt="" style="margin-top:8px;width:160px;height:90px;object-fit:cover;border-radius:8px;border:1px solid var(--bg-line)">
                <?php endif; ?>
              </div>
              <div class="bg-field"><label for="nxbg-bg-overlay" class="<?php echo s(ui_field_label_classes()); ?>">Oscurecer imagen (legibilidad del texto): <span id="nxbg-ov-val"><?php echo (int)$theme['bg_overlay']; ?></span>%</label>
                <input id="nxbg-bg-overlay" type="range" name="theme_bg_overlay" min="0" max="85" step="5" value="<?php echo (int)$theme['bg_overlay']; ?>"
                       oninput="document.getElementById('nxbg-ov-val').textContent=this.value" style="width:100%;accent-color:var(--bg-accent)">
                <p class="bg-hint">La imagen cubre toda la página con efecto fijo al hacer scroll. Se aplica en la página del blog (enlace directo); embebido en tu web, el fondo lo pone tu propia página.</p>
              </div>
            </div>

            <div class="bg-grid-2" style="margin-bottom:14px">
              <div class="bg-field" style="margin-top:0"><label for="nxbg-font-head" class="<?php echo s(ui_field_label_classes()); ?>">Fuente de títulos</label>
                <input id="nxbg-font-head" type="text" name="theme_font_head" value="<?php echo s((string)$theme['font_head']); ?>" placeholder="inherit = heredar de la web" class="<?php echo s(ui_field_classes('text')); ?>"></div>
              <div class="bg-field" style="margin-top:0"><label for="nxbg-font-body" class="<?php echo s(ui_field_label_classes()); ?>">Fuente del texto</label>
                <input id="nxbg-font-body" type="text" name="theme_font_body" value="<?php echo s((string)$theme['font_body']); ?>" placeholder="inherit = heredar de la web" class="<?php echo s(ui_field_classes('text')); ?>"></div>
            </div>

            <div class="bg-field" style="max-width:200px"><label for="nxbg-radius" class="<?php echo s(ui_field_label_classes()); ?>">Radio de esquinas</label>
              <input id="nxbg-radius" type="text" name="theme_radius" value="<?php echo s((string)$theme['radius']); ?>" placeholder="14px" class="<?php echo s(ui_field_classes('text', 'md', 'block', 'mono')); ?>"></div>
          </div>
        </div>

        <!-- BANNER DE CABECERA -->
        <div id="bg-guide-banner" class="bg-card">
          <div class="bg-card-hd">
            <h2 class="bg-h2" style="display:flex;align-items:center;gap:8px"><?php echo bg_ico('image'); ?> Banner de cabecera</h2>
            <p class="bg-sub">Imagen propia detrás del título y subtítulo de la portada (más pequeña que el fondo de página, cubre solo la cabecera).</p>
          </div>
          <div class="bg-card-bd">
            <div class="bg-field" style="margin-top:0"><label for="nxbg-header-img" class="<?php echo s(ui_field_label_classes()); ?>">Imagen del banner (URL o sube un archivo)</label>
              <div class="bg-row" style="gap:8px;flex-wrap:nowrap">
                <input type="text" name="theme_header_image" id="nxbg-header-img" value="<?php echo s((string)$theme['header_image']); ?>" class="<?php echo s(ui_field_classes('text', 'md', 'block')); ?>" placeholder="https://…/banner.jpg">
                <input type="file" id="nxbg-header-upload" accept=".jpg,.jpeg,.png,.gif,.webp,.avif,.svg" data-core-filepond data-core-filepond-store-as-file="false" data-core-filepond-instant-upload="false" data-core-filepond-multiple="false" data-core-filepond-max-files="1" data-core-filepond-max-file-size="25MB" data-core-filepond-accepted-file-types=".jpg,.jpeg,.png,.gif,.webp,.avif,.svg" data-core-filepond-expected-types="JPG, PNG, GIF, WEBP, AVIF o SVG" data-core-filepond-label-idle="Subir banner">
              </div>
              <?php if ((string)$theme['header_image'] !== ''): ?>
              <img src="<?php echo s(bg_image_url((string)$theme['header_image'])); ?>" alt="" style="margin-top:8px;width:220px;height:90px;object-fit:cover;border-radius:8px;border:1px solid var(--bg-line)">
              <?php endif; ?>
              <p class="bg-hint">Vacío = sin banner (la cabecera se ve como texto simple sobre el fondo de página).</p>
            </div>

            <div class="bg-grid-2" style="margin-top:14px">
              <div class="bg-field" style="margin-top:0"><label for="nxbg-header-effect" class="<?php echo s(ui_field_label_classes()); ?>">Efecto sobre la imagen</label>
                <select id="nxbg-header-effect" name="theme_header_effect" data-core-select="1" class="<?php echo s(ui_field_classes('select')); ?>">
                  <?php foreach ([
                      'none'     => 'Ninguno (imagen tal cual)',
                      'dark'     => 'Oscurecer (legibilidad)',
                      'gradient' => 'Degradado hacia abajo',
                      'blur'     => 'Desenfoque',
                      'zoom'     => 'Zoom lento animado (Ken Burns)',
                      'grain'    => 'Grano / textura de ruido',
                  ] as $fxv => $fxl): ?>
                  <option value="<?php echo $fxv; ?>" <?php echo (string)$theme['header_effect'] === $fxv ? 'selected' : ''; ?>><?php echo $fxl; ?></option>
                  <?php endforeach; ?>
                </select></div>
              <div class="bg-field" style="margin-top:0"><label for="nxbg-header-height" class="<?php echo s(ui_field_label_classes()); ?>">Altura del banner</label>
                <select id="nxbg-header-height" name="theme_header_height" data-core-select="1" class="<?php echo s(ui_field_classes('select')); ?>">
                  <?php foreach (['sm' => 'Baja', 'md' => 'Media', 'lg' => 'Alta'] as $hv => $hl): ?>
                  <option value="<?php echo $hv; ?>" <?php echo (string)$theme['header_height'] === $hv ? 'selected' : ''; ?>><?php echo $hl; ?></option>
                  <?php endforeach; ?>
                </select></div>
            </div>
          </div>
        </div>

        <!-- ESTRUCTURA -->
        <div id="bg-guide-estructura" class="bg-card">
          <div class="bg-card-hd"><h2 class="bg-h2" style="display:flex;align-items:center;gap:8px"><?php echo bg_ico('layout-template'); ?> Estructura del blog</h2></div>
          <div class="bg-card-bd">

            <div class="bg-grid-2" style="margin-bottom:18px">
              <div class="bg-field" style="margin-top:0"><label for="nxbg-cover-title" class="<?php echo s(ui_field_label_classes()); ?>">Título de la portada</label>
                <input id="nxbg-cover-title" type="text" name="cover_title" value="<?php echo s((string)$layout['cover_title']); ?>" placeholder="(vacío = nombre del blog)" class="<?php echo s(ui_field_classes('text')); ?>"></div>
              <div class="bg-field" style="margin-top:0"><label for="nxbg-cover-subtitle" class="<?php echo s(ui_field_label_classes()); ?>">Subtítulo de la portada</label>
                <input id="nxbg-cover-subtitle" type="text" name="cover_subtitle" value="<?php echo s((string)$layout['cover_subtitle']); ?>" placeholder="(vacío = descripción del blog)" class="<?php echo s(ui_field_classes('text')); ?>"></div>
            </div>

            <p class="bg-label">Elementos visibles</p>
            <div class="nxbg-switches" style="margin-bottom:18px">
              <?php foreach ($showFields as $fk => $fl): ?>
              <div class="bg-switch-row">
                <input type="hidden" name="<?php echo s($fk); ?>" value="0">
                <?php $coreFormChoice = ['type' => 'checkbox', 'name' => $fk, 'id' => 'nxbg-' . $fk, 'value' => '1', 'label' => $fl, 'checked' => !empty($layout[$fk]), 'attributes' => ['aria-label' => $fl]]; include dirname(__DIR__, 3) . '/views/partials/core_form_choice.php'; ?>
              </div>
              <?php endforeach; ?>
            </div>

            <p class="bg-label">Canales de compartir</p>
            <div class="bg-row" style="gap:8px;margin-bottom:18px">
              <?php foreach ($shareChannels as $chk => $chl): $on = in_array($chk, (array)$layout['share_channels'], true); ?>
              <?php $coreFormChoice = ['type' => 'checkbox', 'name' => 'share_channels[]', 'id' => 'nxbg-share-' . $chk, 'value' => $chk, 'label' => $chl, 'checked' => $on, 'attributes' => ['aria-label' => $chl]]; include dirname(__DIR__, 3) . '/views/partials/core_form_choice.php'; ?>
              <?php endforeach; ?>
            </div>

            <div class="bg-grid-2">
              <div class="bg-field" style="margin-top:0"><label for="nxbg-card-style" class="<?php echo s(ui_field_label_classes()); ?>">Estilo de tarjetas</label>
                <select id="nxbg-card-style" name="card_style" data-core-select="1" class="<?php echo s(ui_field_classes('select')); ?>">
                  <option value="grid" <?php echo $layout['card_style'] !== 'list' ? 'selected' : ''; ?>>Cuadrícula</option>
                  <option value="list" <?php echo $layout['card_style'] === 'list' ? 'selected' : ''; ?>>Lista</option>
                </select></div>
              <div class="bg-field" style="margin-top:0"><label for="nxbg-card-size" class="<?php echo s(ui_field_label_classes()); ?>">Tamaño de tarjetas</label>
                <select id="nxbg-card-size" name="card_size" data-core-select="1" class="<?php echo s(ui_field_classes('select')); ?>">
                  <?php foreach (['sm' => 'Pequeñas', 'md' => 'Medianas', 'lg' => 'Grandes'] as $csv => $csl): ?>
                  <option value="<?php echo $csv; ?>" <?php echo (string)$layout['card_size'] === $csv ? 'selected' : ''; ?>><?php echo $csl; ?></option>
                  <?php endforeach; ?>
                </select></div>
            </div>
            <div class="bg-field">
              <label for="nxbg-posts-per-page" class="<?php echo s(ui_field_label_classes()); ?>">Posts por página</label>
              <input id="nxbg-posts-per-page" type="number" name="posts_per_page" min="1" max="50" value="<?php echo (int)$layout['posts_per_page']; ?>" class="<?php echo s(ui_field_classes('text', 'md', 'auto')); ?>" style="max-width:140px">
            </div>
          </div>
        </div>

        <!-- BLOQUES PERSONALIZADOS -->
        <div id="bg-guide-bloques" class="bg-card"
             x-data='nxbgBlocks(<?php echo json_encode([
                 'header' => (array)$layout['header_blocks'],
                 'footer' => (array)$layout['footer_blocks'],
             ], JSON_UNESCAPED_UNICODE | JSON_HEX_APOS); ?>)'>
          <div class="bg-card-hd">
            <h2 class="bg-h2" style="display:flex;align-items:center;gap:8px"><?php echo bg_ico('blocks'); ?> Bloques personalizados</h2>
            <p class="bg-sub">Añade títulos, textos o separadores encima y debajo de la lista de posts. Todo opcional.</p>
          </div>
          <div class="bg-card-bd">
            <input type="hidden" name="header_blocks" :value="JSON.stringify(header)">
            <input type="hidden" name="footer_blocks" :value="JSON.stringify(footer)">

            <template x-for="zone in ['header','footer']" :key="zone">
              <div style="margin-bottom:16px">
                <div class="bg-row-between" style="align-items:center;margin-bottom:8px">
                  <span class="bg-label" style="margin-bottom:0" x-text="zone==='header' ? 'Encima de la lista de posts' : 'Debajo de la lista de posts'"></span>
                  <?php echo $renderCoreAction(['label' => 'Añadir bloque', 'icon' => 'plus', 'size' => 'compact', 'attributes' => ['x-on:click' => 'add(zone)']]); ?>
                </div>
                <template x-if="!list(zone).length">
                  <p class="bg-hint" style="border:1px dashed var(--bg-line);border-radius:var(--bg-r-sm);padding:9px 12px;margin-top:0">Sin bloques.</p>
                </template>
                <template x-for="(b, i) in list(zone)" :key="zone + i">
                  <div class="bg-row" style="gap:6px;margin-bottom:8px;flex-wrap:nowrap;align-items:center">
                    <select x-model="b.type" data-core-select="1" aria-label="Tipo de bloque" class="<?php echo s(ui_field_classes('select', 'md', 'auto')); ?>" style="width:120px;flex:none">
                      <option value="heading">Título</option>
                      <option value="text">Texto</option>
                      <option value="divider">Separador</option>
                    </select>
                    <input type="text" x-model="b.text" x-show="b.type!=='divider'" maxlength="500" aria-label="Contenido del bloque" placeholder="Contenido del bloque…" class="<?php echo s(ui_field_classes('text', 'md', 'auto')); ?> bg-grow">
                    <span x-show="b.type==='divider'" class="bg-grow" style="border-top:1px dashed var(--bg-line)"></span>
                    <?php echo $renderCoreAction(['label' => 'Subir', 'icon' => 'chevron-up', 'size' => 'icon', 'attributes' => ['x-on:click' => 'move(zone, i, -1)', ':disabled' => 'i===0', 'title' => 'Subir']]); ?>
                    <?php echo $renderCoreAction(['label' => 'Bajar', 'icon' => 'chevron-down', 'size' => 'icon', 'attributes' => ['x-on:click' => 'move(zone, i, 1)', ':disabled' => 'i===list(zone).length-1', 'title' => 'Bajar']]); ?>
                    <?php echo $renderCoreAction(['label' => 'Quitar', 'icon' => 'x', 'variant' => 'danger', 'size' => 'icon', 'attributes' => ['x-on:click' => 'remove(zone, i)', 'title' => 'Quitar']]); ?>
                  </div>
                </template>
              </div>
            </template>
          </div>
        </div>

        <div class="bg-row" style="justify-content:flex-end;align-items:center">
          <?php echo $renderCoreAction(['element' => 'a', 'href' => 'router.php?view=blog_panel', 'label' => 'Volver', 'attributes' => ['hx-get' => 'router.php?view=blog_panel', 'hx-target' => '#main-content', 'hx-swap' => 'innerHTML', 'hx-push-url' => 'true']]); ?>
          <?php echo $renderCoreAction(['label' => 'Guardar y publicar cambios', 'icon' => 'save', 'variant' => 'primary', 'type' => 'submit']); ?>
        </div>
      </form>

      <!-- ── Columna derecha: preview en vivo ──────────────────────────────── -->
      <div class="bg-card nxbg-preview-col" style="overflow:hidden">
        <div class="bg-card-hd bg-row-between" style="align-items:center;padding:12px 16px">
          <p class="bg-label" style="margin-bottom:0;display:flex;align-items:center;gap:6px"><?php echo bg_ico('eye'); ?> Vista previa (así se verá embebido)</p>
          <?php echo $renderCoreAction(['element' => 'a', 'href' => (string) $preview, 'label' => 'Abrir', 'icon' => 'external-link', 'variant' => 'ghost', 'size' => 'compact', 'attributes' => ['hx-boost' => 'false', 'target' => '_blank', 'rel' => 'noopener']]); ?>
        </div>
        <?php // Preview server-side (srcdoc): se ve SIEMPRE, sin depender de la
              // resolución del alias público ni de X-Frame-Options. ?>
        <iframe id="nxbg-preview" srcdoc="<?php echo s(bg_preview_srcdoc($blog)); ?>" title="Vista previa del blog" style="width:100%;height:78vh;border:0;background:<?php echo s($theme['bg']); ?>;display:block"></iframe>
      </div>
    </div>

  </div></div>
</div>

<style>
.nxbg-design-grid{display:grid;grid-template-columns:1fr 1fr;gap:16px;align-items:start;}
.nxbg-design-grid > form{min-width:0;}
.nxbg-preview-col{position:sticky;top:16px;}
.nxbg-colors{display:grid;grid-template-columns:repeat(3,1fr);gap:12px;}
.nxbg-switches{display:grid;grid-template-columns:1fr 1fr;gap:0 20px;}
@media(max-width:1100px){.nxbg-design-grid{grid-template-columns:1fr;}.nxbg-preview-col{position:static;}}
@media(max-width:640px){.nxbg-colors{grid-template-columns:1fr 1fr;}.nxbg-switches{grid-template-columns:1fr;}}
</style>

<?php
if (is_array($flash) && (!empty($flash['msg']) || !empty($flash['error']))) {
    $msg  = (string)($flash['msg'] ?? $flash['error']);
    $type = (string)($flash['type'] ?? (!empty($flash['ok']) ? 'success' : 'error'));
    echo '<script data-fragment-script="blog-design-2">window.dispatchEvent(new CustomEvent("cp-toast",{detail:{msg:' . json_encode($msg, JSON_UNESCAPED_UNICODE) . ',type:' . json_encode($type) . '}}));</script>';
}
?>

<script data-fragment-script="blog-design">
(function () {
  // Factoría del x-data de bloques: en window ANTES de que Alpine procese el
  // fragmento (Alpine evalúa la expresión x-data buscando nxbgBlocks global).
  window.nxbgBlocks = window.nxbgBlocks || function (initial) {
    return {
      header: (initial && initial.header) || [],
      footer: (initial && initial.footer) || [],
      list: function (zone) { return this[zone]; },
      add: function (zone) { this[zone].push({ type: 'heading', text: '' }); },
      remove: function (zone, i) { this[zone].splice(i, 1); },
      move: function (zone, i, dir) {
        var arr = this[zone], j = i + dir;
        if (j < 0 || j >= arr.length) return;
        var tmp = arr[i]; arr[i] = arr[j]; arr[j] = tmp;
        this[zone] = arr.slice();
      }
    };
  };

  if (!window.__bgDesignInit) {
    window.__bgDesignInit = true;

    // Sincronía input color ↔ campo de texto hex (delegado, sobrevive a swaps)
    document.addEventListener('input', function (e) {
      var t = e.target;
      if (t && t.dataset && t.dataset.bgColorFor) {
        var txt = document.getElementById(t.dataset.bgColorFor);
        if (txt) txt.value = t.value;
      }
      if (t && t.id && t.id.indexOf('nxbg-th-') === 0 && /^#[0-9a-fA-F]{6}$/.test(t.value)) {
        var pick = document.querySelector('[data-bg-color-for="' + t.id + '"]');
        if (pick) pick.value = t.value;
      }
    });

    // URL de API con el esquema de la página (evita bloqueo http↔https)
    function nxbgApiUrl(u) {
      return (location.protocol === 'https:' && u && u.indexOf('http://') === 0) ? 'https://' + u.slice(7) : u;
    }
    function nxbgToast(msg, type) {
      window.dispatchEvent(new CustomEvent('cp-toast', { detail: { msg: msg, type: type || 'info' } }));
      var t = document.createElement('div');
      t.className = 'bg-toast' + (type === 'error' ? ' is-err' : '');
      t.textContent = msg;
      (document.getElementById('nxbg-design') || document.body).appendChild(t);
      requestAnimationFrame(function () { t.classList.add('is-on'); });
      setTimeout(function () { t.classList.remove('is-on'); setTimeout(function () { t.remove(); }, 300); }, 3500);
    }

    // «Guardar y publicar cambios» → fetch directo a blog/api (sin htmx)
    document.addEventListener('submit', function (e) {
      var form = e.target && e.target.id === 'nxbg-design-form' ? e.target : null;
      if (!form) return;
      e.preventDefault();
      var btn = form.querySelector('button[type=submit]');
      if (btn) btn.disabled = true;
      fetch(nxbgApiUrl(form.dataset.apiSave), { method: 'POST', body: new FormData(form), credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
        .then(function (x) { return x.text(); })
        .then(function (t) {
          var r = null;
          try { r = JSON.parse(t); } catch (err) { var m = t.match(/\{"ok".*\}/); if (m) { try { r = JSON.parse(m[0]); } catch (e2) {} } }
          if (btn) btn.disabled = false;
          if (r && r.ok) {
            nxbgToast(r.msg || 'Diseño guardado. Los cambios ya están publicados.', 'success');
            var bid = form.querySelector('[name=blog_id]').value;
            var dest = 'router.php?view=blog_design&blog_id=' + bid;
            if (window.htmx && document.getElementById('main-content')) htmx.ajax('GET', dest, { target: '#main-content', swap: 'innerHTML' });
            else location.href = dest;
          } else {
            console.error('[blog] design_save respuesta ilegible:', (t || '').slice(0, 600));
            nxbgToast((r && (r.msg || r.error)) || 'No se pudo guardar el diseño. Mira la consola (F12).', 'error');
          }
        })
        .catch(function (err) {
          if (btn) btn.disabled = false;
          console.error('[blog] design_save fallo de red:', err);
          nxbgToast('Error de red al guardar: ' + err.message, 'error');
        });
    });

    // «Activar blog» (banner de blog inactivo) → blog_save con status=active
    document.addEventListener('click', function (e) {
      var btn = e.target && e.target.closest ? e.target.closest('#nxbg-activate-blog') : null;
      if (!btn) return;
      var form = document.getElementById('nxbg-design-form');
      var fd = new FormData();
      fd.append('id', btn.dataset.id); fd.append('name', btn.dataset.name);
      fd.append('site_url', btn.dataset.site || ''); fd.append('description', btn.dataset.desc || '');
      fd.append('status', 'active');
      fetch(nxbgApiUrl(form ? form.dataset.apiBlogsave : ''), { method: 'POST', body: fd, credentials: 'same-origin' })
        .then(function (x) { return x.json(); }).catch(function () { return null; })
        .then(function (r) {
          nxbgToast(r && r.ok ? 'Blog ACTIVADO: ya es visible públicamente.' : (r && r.msg) || 'No se pudo activar', r && r.ok ? 'success' : 'error');
          if (r && r.ok && window.htmx) htmx.ajax('GET', 'router.php?view=blog_design&blog_id=' + btn.dataset.id, { target: '#main-content', swap: 'innerHTML' });
        });
    });

    // Subir imagen de FONDO o de BANNER DE CABECERA → blog_upload_image (vía blog/api)
    window.addEventListener('core:filepond:addfile', function (event) {
      var detail = event.detail || {};
      var inp = detail.input;
      var targets = { 'nxbg-bg-upload': 'nxbg-bg-img', 'nxbg-header-upload': 'nxbg-header-img' };
      var fileItem = detail.fileItem;
      var file = fileItem && fileItem.file;
      if (detail.error || !inp || !targets[inp.id] || !file) return;
      var destId = targets[inp.id];
      var form = document.getElementById('nxbg-design-form');
      var fd = new FormData();
      fd.append('file', file);
      fetch(nxbgApiUrl(form ? form.dataset.apiUpload : ''), { method: 'POST', body: fd, credentials: 'same-origin' })
        .then(function (x) { return x.json(); }).catch(function () { return null; })
        .then(function (r) {
          if (r && r.ok && r.path) {
            var t = document.getElementById(destId);
            if (t) t.value = r.path;
            nxbgToast('Imagen subida. Pulsa «Guardar y publicar cambios» para aplicarla.', 'success');
          } else {
            nxbgToast((r && r.error) || 'No se pudo subir la imagen.', 'error');
          }
          if (detail.pond && fileItem && typeof detail.pond.removeFile === 'function') detail.pond.removeFile(fileItem.id);
        });
    });

    // «Analizar web destino» → blog_fetch_theme
    document.addEventListener('click', function (e) {
      var btn = e.target && e.target.closest ? e.target.closest('#nxbg-fetch-theme') : null;
      if (!btn) return;
      var root = document.getElementById('nxbg-design');
      if (!root) return;
      btn.disabled = true;
      var actionLabel = btn.querySelector('.core-action__label');
      if (actionLabel) actionLabel.textContent = 'Analizando…';
      var form = document.getElementById('nxbg-design-form');
      var fd = new FormData();
      fd.append('blog_id', form ? form.querySelector('[name=blog_id]').value : '0');
      fetch(nxbgApiUrl(form ? form.dataset.apiTheme : ''), { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
        .then(function (x) { return x.json(); }).catch(function () { return null; })
        .then(function (r) {
          if (r && r.ok) {
            window.dispatchEvent(new CustomEvent('cp-toast', { detail: { msg: r.msg || 'Tema extraído de la web destino.', type: 'success' } }));
            var bid = fd.get('blog_id');
            htmx.ajax('GET', 'router.php?view=blog_design&blog_id=' + bid, { target: '#main-content', swap: 'innerHTML' });
          } else {
            window.dispatchEvent(new CustomEvent('cp-toast', { detail: { msg: (r && r.error) || 'No se pudo analizar la web.', type: 'error' } }));
            btn.disabled = false;
            if (actionLabel) actionLabel.textContent = 'Analizar web destino';
          }
        });
    });
  }

  var moduleRoot = document.getElementById('nxbg-design');
  if (moduleRoot && window.CoreFilePond && typeof window.CoreFilePond.mount === 'function') {
    window.CoreFilePond.mount(moduleRoot);
  }
})();
</script>

<script data-fragment-script="bg-guide-steps-design">
window.bgGuideSteps = window.bgGuideSteps || {};
window.bgGuideSteps.design = [
  { sel: null, title: 'Diseño y estructura', text: 'Los cambios de esta pantalla se publican al instante en la web donde esté embebido el blog: no hace falta "publicar" aparte.' },
  { sel: '#bg-guide-tabs', title: 'Secciones del blog', text: 'Posts, Categorías y tags, Plantillas, Diseño y Estadísticas comparten este mismo blog.' },
  { sel: '#bg-guide-tema', title: 'Tema visual', text: 'Modo «Automático»: hereda colores y tipografías analizando la web destino. Modo «Manual»: defines tú cada color y el fondo de página (sólido, degradado o imagen).' },
  { sel: '#bg-guide-banner', title: 'Banner de cabecera', text: 'Imagen propia detrás del título y subtítulo de la portada, con efectos opcionales (oscurecer, degradado, blur, zoom, grano) para que el texto siga siendo legible.' },
  { sel: '#bg-guide-estructura', title: 'Estructura del blog', text: 'Qué elementos se muestran en las tarjetas de posts: cabecera de portada, navegación por categorías, extracto, hashtags, autor, fecha, likes, compartir y vistas.' },
  { sel: '#bg-guide-bloques', title: 'Bloques personalizados', text: 'Añade títulos, textos o separadores encima y debajo de la lista de posts, sin tocar código.' },
  { sel: '.nxbg-preview-col', title: 'Vista previa en vivo', text: 'Refleja exactamente cómo se verá el blog publicado con los cambios que vayas haciendo en el formulario de la izquierda.' }
];
</script>
<?php echo bg_guide_engine_js(); ?>
