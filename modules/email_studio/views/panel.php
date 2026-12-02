<?php
/** @var PDO $pdo */
require_once __DIR__ . '/../includes/guide.php';

// Load existing template for editing (when coming from templates gallery)
$editId       = (int)($_GET['edit_id'] ?? 0);
$editTemplate = null;
if ($editId > 0) {
    try {
        $stmt = $pdo->prepare('SELECT id, name, category, creation_mode, brand_name, subject_line, html_content, colors_json FROM es_templates WHERE id = :id');
        $stmt->execute([':id' => $editId]);
        $editTemplate = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    } catch (Throwable $e) { $editTemplate = null; }
}

// Load custom formats
$customFormats = [];
try {
    $stmt = $pdo->query('SELECT id, name, width_px, height_px FROM es_custom_formats ORDER BY id DESC LIMIT 20');
    $customFormats = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
} catch (Throwable $e) { $customFormats = []; }

$editTemplateJson   = $editTemplate ? json_encode($editTemplate) : 'null';
$customFormatsJson  = json_encode($customFormats);
?>
<!-- hx-history="false": el HTML con imágenes base64 revienta la cuota de localStorage del snapshot de HTMX (htmx:historyCacheError) -->
<div id="es-root" x-data="emailStudio()" hx-history="false" class="flex flex-col min-h-full" style="min-height:calc(100vh - 64px);">

  <!-- ═══════════════════════ HEADER ═══════════════════════ -->
  <div class="flex items-center justify-between px-6 py-4 border-b border-secondary/10 bg-surface shrink-0">
    <div class="flex items-center gap-3">
      <span class="inline-flex h-9 w-9 items-center justify-center rounded-lg bg-tertiary/10 text-tertiary">
        <i data-core-icon="mail" class="w-5 h-5"></i>
      </span>
      <div>
        <p class="label-mono text-[10px] text-secondary uppercase tracking-widest">Módulo</p>
        <h1 class="text-xl font-display font-bold text-primary leading-tight">Email Studio</h1>
      </div>
    </div>
    <div class="flex items-center gap-2">
      <!-- Nav: Plantillas guardadas -->
      <a id="es-guide-plantillas" href="#" hx-get="router.php?view=email_studio_templates" hx-target="#main-content"
         class="flex items-center gap-2 px-3 py-1.5 rounded-md border border-secondary/20 label-mono text-[10px] text-secondary hover:border-tertiary/40 hover:text-tertiary transition-colors">
        <i data-core-icon="layout-grid" class="w-3.5 h-3.5"></i>
        Plantillas guardadas
      </a>
      <!-- Reset to selector -->
      <button id="es-guide-nuevo" @click="resetToSelect()" x-show="step !== 'select'"
              class="flex items-center gap-2 px-3 py-1.5 rounded-md border border-secondary/20 label-mono text-[10px] text-secondary hover:border-secondary/40 transition-colors">
        <i data-core-icon="plus" class="w-3.5 h-3.5"></i>
        Nuevo email
      </button>
      <?= es_guide_button('panel') ?>
    </div>
  </div>

  <!-- ═══════════════════════ MODE TABS (shown during form/generating/compare/editor) ═══════════════════════ -->
  <div role="group" aria-label="Modo de creación del email" x-show="step !== 'select' && step !== 'editor'" x-transition class="flex items-center gap-1 px-6 pt-4 pb-0 shrink-0">
    <button type="button" @click="switchMode('brand')" :aria-pressed="mode === 'brand'"
            class="<?= s(ui_button_classes('secondary', 'sm')) ?> <?= s(ui_selectable_classes('toggle')) ?>">
      <i data-core-icon="palette" class="w-3 h-3"></i> Marca
    </button>
    <button type="button" @click="switchMode('url')" :aria-pressed="mode === 'url'"
            class="<?= s(ui_button_classes('secondary', 'sm')) ?> <?= s(ui_selectable_classes('toggle')) ?>">
      <i data-core-icon="globe" class="w-3 h-3"></i> Desde URL
    </button>
    <button type="button" @click="switchMode('image')" :aria-pressed="mode === 'image'"
            class="<?= s(ui_button_classes('secondary', 'sm')) ?> <?= s(ui_selectable_classes('toggle')) ?>">
      <i data-core-icon="image" class="w-3 h-3"></i> Desde Imagen
    </button>
  </div>

  <!-- ═══════════════════════ STEP: SELECT ═══════════════════════ -->
  <div x-show="step === 'select'" x-transition class="flex-1 flex flex-col items-center justify-start px-6 pt-8 pb-12 gap-10">
    <div class="w-full max-w-7xl rounded-2xl px-10 py-10 text-center"
         style="background:linear-gradient(135deg,rgba(99,102,241,0.18) 0%,#16161e 55%);border:1px solid rgba(99,102,241,0.2);box-shadow:0 4px 24px rgba(0,0,0,0.35);">
      <p class="label-mono text-[10px] uppercase tracking-widest mb-2" style="color:rgba(165,180,252,0.7);">Generador de Emails con IA</p>
      <h2 class="text-3xl font-display font-bold text-white mb-3">¿Cómo quieres crear tu email?</h2>
      <p class="text-sm leading-relaxed" style="color:rgba(255,255,255,0.5);">Elige el modo de creación que mejor se adapte a tu flujo de trabajo. La IA aplicará técnicas de neuromarketing y copywriting persuasivo en todos los modos.</p>
    </div>
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5 w-full max-w-7xl mt-4">

      <!-- Card 1: Brand -->
      <div id="es-guide-card-marca" @click="selectMode('brand')" data-motion-pop="1"
           class="cursor-pointer rounded-2xl p-6 flex flex-col gap-4 transition-all duration-200 min-h-72"
           style="background:linear-gradient(135deg,rgba(220,38,38,0.18) 0%,#16161e 55%);border:1px solid rgba(220,38,38,0.2);box-shadow:0 4px 24px rgba(0,0,0,0.35);"
           @mouseenter="$el.style.borderColor='rgba(220,38,38,0.45)';$el.style.boxShadow='0 8px 32px rgba(220,38,38,0.2),0 4px 24px rgba(0,0,0,0.4)';$el.style.transform='translateY(-2px)'"
           @mouseleave="$el.style.borderColor='rgba(220,38,38,0.2)';$el.style.boxShadow='0 4px 24px rgba(0,0,0,0.35)';$el.style.transform='translateY(0)'">
        <div class="inline-flex h-11 w-11 items-center justify-center rounded-xl" style="background:#dc2626;">
          <i data-core-icon="palette" class="w-5 h-5 text-white"></i>
        </div>
        <div>
          <h3 class="font-display font-bold text-white text-base mb-1">Identidad Visual</h3>
          <p class="text-sm leading-relaxed" style="color:rgba(255,255,255,0.5);">Sube tu logo, colores e información para generar un email único y alineado con tu identidad.</p>
        </div>
        <button class="mt-auto px-4 py-2 rounded-full label-mono text-[10px] uppercase tracking-widest font-semibold transition-all duration-200"
                style="background:rgba(220,38,38,0.12);border:1px solid rgba(220,38,38,0.5);color:#f87171;"
                @mouseenter="$event.currentTarget.style.background='rgba(220,38,38,0.25)';$event.currentTarget.style.borderColor='rgba(220,38,38,0.8)'"
                @mouseleave="$event.currentTarget.style.background='rgba(220,38,38,0.12)';$event.currentTarget.style.borderColor='rgba(220,38,38,0.5)'">
          Comenzar →
        </button>
      </div>

      <!-- Card 2: URL -->
      <div id="es-guide-card-url" @click="selectMode('url')" data-motion-pop="1"
           class="cursor-pointer rounded-2xl p-6 flex flex-col gap-4 transition-all duration-200 min-h-72"
           style="background:linear-gradient(135deg,rgba(6,182,212,0.18) 0%,#16161e 55%);border:1px solid rgba(6,182,212,0.2);box-shadow:0 4px 24px rgba(0,0,0,0.35);"
           @mouseenter="$el.style.borderColor='rgba(6,182,212,0.45)';$el.style.boxShadow='0 8px 32px rgba(6,182,212,0.2),0 4px 24px rgba(0,0,0,0.4)';$el.style.transform='translateY(-2px)'"
           @mouseleave="$el.style.borderColor='rgba(6,182,212,0.2)';$el.style.boxShadow='0 4px 24px rgba(0,0,0,0.35)';$el.style.transform='translateY(0)'">
        <div class="inline-flex h-11 w-11 items-center justify-center rounded-xl" style="background:#0891b2;">
          <i data-core-icon="globe" class="w-5 h-5 text-white"></i>
        </div>
        <div>
          <h3 class="font-display font-bold text-white text-base mb-1">Sincronización Web</h3>
          <p class="text-sm leading-relaxed" style="color:rgba(255,255,255,0.5);">Pega la URL de tu web y describe cómo quieres el email. La IA extrae colores, tipografía y tono de marca.</p>
        </div>
        <button class="mt-auto px-4 py-2 rounded-full label-mono text-[10px] uppercase tracking-widest font-semibold transition-all duration-200"
                style="background:rgba(6,182,212,0.12);border:1px solid rgba(6,182,212,0.5);color:#67e8f9;"
                @mouseenter="$event.currentTarget.style.background='rgba(6,182,212,0.25)';$event.currentTarget.style.borderColor='rgba(6,182,212,0.8)'"
                @mouseleave="$event.currentTarget.style.background='rgba(6,182,212,0.12)';$event.currentTarget.style.borderColor='rgba(6,182,212,0.5)'">
          Comenzar →
        </button>
      </div>

      <!-- Card 3: Image -->
      <div id="es-guide-card-imagen" @click="selectMode('image')" data-motion-pop="1"
           class="cursor-pointer rounded-2xl p-6 flex flex-col gap-4 transition-all duration-200 min-h-72"
           style="background:linear-gradient(135deg,rgba(16,185,129,0.18) 0%,#16161e 55%);border:1px solid rgba(16,185,129,0.2);box-shadow:0 4px 24px rgba(0,0,0,0.35);"
           @mouseenter="$el.style.borderColor='rgba(16,185,129,0.45)';$el.style.boxShadow='0 8px 32px rgba(16,185,129,0.2),0 4px 24px rgba(0,0,0,0.4)';$el.style.transform='translateY(-2px)'"
           @mouseleave="$el.style.borderColor='rgba(16,185,129,0.2)';$el.style.boxShadow='0 4px 24px rgba(0,0,0,0.35)';$el.style.transform='translateY(0)'">
        <div class="inline-flex h-11 w-11 items-center justify-center rounded-xl" style="background:#059669;">
          <i data-core-icon="scan-eye" class="w-5 h-5 text-white"></i>
        </div>
        <div>
          <h3 class="font-display font-bold text-white text-base mb-1">Ingeniería Inversa</h3>
          <p class="text-sm leading-relaxed" style="color:rgba(255,255,255,0.5);">Sube una captura de un email que te guste y lo adaptamos completamente a tu marca y mensaje.</p>
        </div>
        <button class="mt-auto px-4 py-2 rounded-full label-mono text-[10px] uppercase tracking-widest font-semibold transition-all duration-200"
                style="background:rgba(16,185,129,0.12);border:1px solid rgba(16,185,129,0.5);color:#6ee7b7;"
                @mouseenter="$event.currentTarget.style.background='rgba(16,185,129,0.25)';$event.currentTarget.style.borderColor='rgba(16,185,129,0.8)'"
                @mouseleave="$event.currentTarget.style.background='rgba(16,185,129,0.12)';$event.currentTarget.style.borderColor='rgba(16,185,129,0.5)'">
          Comenzar →
        </button>
      </div>

      <!-- Card 4: Templates -->
      <div id="es-guide-card-plantilla" @click="htmx.ajax('GET','router.php?view=email_studio_templates',{target:'#main-content',swap:'innerHTML'})" data-motion-pop="1"
           class="cursor-pointer rounded-2xl p-6 flex flex-col gap-4 transition-all duration-200 min-h-72"
           style="background:linear-gradient(135deg,rgba(168,85,247,0.18) 0%,#16161e 55%);border:1px solid rgba(168,85,247,0.2);box-shadow:0 4px 24px rgba(0,0,0,0.35);"
           @mouseenter="$el.style.borderColor='rgba(168,85,247,0.45)';$el.style.boxShadow='0 8px 32px rgba(168,85,247,0.2),0 4px 24px rgba(0,0,0,0.4)';$el.style.transform='translateY(-2px)'"
           @mouseleave="$el.style.borderColor='rgba(168,85,247,0.2)';$el.style.boxShadow='0 4px 24px rgba(0,0,0,0.35)';$el.style.transform='translateY(0)'">
        <div class="inline-flex h-11 w-11 items-center justify-center rounded-xl" style="background:#a855f7;">
          <i data-core-icon="layout-template" class="w-5 h-5 text-white"></i>
        </div>
        <div>
          <h3 class="font-display font-bold text-white text-base mb-1">Desde Plantilla</h3>
          <p class="text-sm leading-relaxed" style="color:rgba(255,255,255,0.5);">Elige una plantilla profesional de nuestra galería y personalízala con tus textos e imágenes.</p>
        </div>
        <button class="mt-auto px-4 py-2 rounded-full label-mono text-[10px] uppercase tracking-widest font-semibold transition-all duration-200"
                style="background:rgba(168,85,247,0.12);border:1px solid rgba(168,85,247,0.5);color:#d8b4fe;"
                @mouseenter="$event.currentTarget.style.background='rgba(168,85,247,0.25)';$event.currentTarget.style.borderColor='rgba(168,85,247,0.8)'"
                @mouseleave="$event.currentTarget.style.background='rgba(168,85,247,0.12)';$event.currentTarget.style.borderColor='rgba(168,85,247,0.5)'">
          Ver galería →
        </button>
      </div>

    </div>
  </div>

  <!-- ═══════════════════════ STEP: FORM ═══════════════════════ -->
  <div x-show="step === 'form'" x-transition class="flex-1 flex gap-0 overflow-hidden">

    <!-- Left: Form -->
    <div class="flex-1 overflow-y-auto px-6 py-5 space-y-4">

      <!-- Error inline (reemplaza alert) -->
      <div x-show="genError !== ''" x-transition
           class="bg-red-500/10 border border-red-500/30 rounded-xl px-4 py-3 flex items-start gap-3">
        <i data-core-icon="alert-circle" class="w-4 h-4 text-red-500 shrink-0 mt-0.5"></i>
        <div class="flex-1">
          <p class="label-mono text-[10px] text-red-700 font-bold mb-0.5">Error al generar</p>
          <p class="label-mono text-[10px] text-red-600" x-text="genError"></p>
        </div>
        <button @click="genError = ''" class="text-red-400 hover:text-red-600">
          <i data-core-icon="x" class="w-3.5 h-3.5"></i>
        </button>
      </div>

      <!-- ── MODE 1: BRAND ── -->
      <template x-if="mode === 'brand'">
        <div class="space-y-4">

          <!-- Section A: Brand Identity -->
          <details open class="bg-surface border border-secondary/10 rounded-xl overflow-hidden">
            <summary class="flex items-center gap-3 px-5 py-3.5 cursor-pointer select-none font-display font-bold text-primary text-sm">
              <span class="inline-flex h-6 w-6 items-center justify-center rounded-md bg-tertiary/10 text-tertiary text-xs font-bold">A</span>
              Identidad de Marca
            </summary>
            <div class="px-5 pb-5 pt-2 space-y-4 border-t border-secondary/10">
              <!-- Logo upload -->
              <div>
                <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Logo de la marca</label>
                <div class="flex items-center gap-4">
                  <div x-show="brand.logoPreview" class="h-16 w-16 rounded-lg border border-secondary/20 overflow-hidden flex items-center justify-center bg-neutral" style="height:64px;width:64px;">
                    <img :src="brand.logoPreview" class="max-h-14 max-w-14 object-contain" style="max-height:56px;max-width:56px;object-fit:contain;" />
                  </div>
                  <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?> flex items-center gap-2">
                    <i data-core-icon="upload" class="w-4 h-4"></i>
                    <span x-text="brand.logoPreview ? 'Cambiar logo' : 'Subir logo (PNG, JPG, SVG)'"></span>
                    <input type="file" accept="image/*" class="hidden" @change="handleLogoUpload($event, 'brand')">
                  </label>
                </div>
              </div>

              <!-- Brand Name -->
              <div>
                <label for="es-brand-name" class="<?= s(ui_field_label_classes('sm')) ?>">Nombre de marca <span class="text-red-500">*</span></label>
                <input id="es-brand-name" type="text"
                       x-model="brand.name" @input="brand.name = $event.target.value; genError = ''"
                       maxlength="190" placeholder="Ej: Estudio Creativo Norte"
                       class="<?= s(ui_field_classes('text', 'sm')) ?>">
              </div>

              <!-- Color Palette -->
              <div>
                <label class="<?= s(ui_field_label_classes('sm')) ?>">Paleta de colores</label>
                <div class="space-y-2" data-auto-animate="1">
                  <template x-for="(color, idx) in brand.colors" :key="idx">
                    <div class="flex items-center gap-3">
                      <input type="color" :value="color.hex" @input="color.hex = $event.target.value"
                             :aria-label="'Selector para ' + color.name"
                             class="<?= s(ui_field_classes('color', 'sm', 'auto')) ?> h-9 w-14 rounded-lg cursor-pointer bg-neutral">
                      <input type="text" x-model="color.hex" maxlength="7" @input="validateHex($event, color)"
                             :aria-label="'Código hexadecimal para ' + color.name"
                             class="<?= s(ui_field_classes('text', 'sm', 'auto', 'mono')) ?> w-24 uppercase">
                      <input type="text" x-model="color.name" maxlength="30" placeholder="Nombre del color"
                             :aria-label="'Nombre del color ' + (idx + 1)"
                             class="<?= s(ui_field_classes('text', 'sm', 'auto')) ?> flex-1">
                      <button @click="brand.colors.splice(idx,1)" x-show="brand.colors.length > 1"
                              class="text-secondary hover:text-red-500 transition-colors p-1">
                        <i data-core-icon="x" class="w-3.5 h-3.5"></i>
                      </button>
                    </div>
                  </template>
                </div>
                <button @click="brand.colors.push({hex:'#64748b', name:'Nuevo color'})"
                        class="mt-2 flex items-center gap-1.5 label-mono text-[10px] text-tertiary hover:text-tertiary/70 transition-colors">
                  <i data-core-icon="plus" class="w-3 h-3"></i> Añadir color
                </button>
              </div>
            </div>
          </details>

          <!-- Section B: Email Content -->
          <details open class="bg-surface border border-secondary/10 rounded-xl overflow-hidden">
            <summary class="flex items-center gap-3 px-5 py-3.5 cursor-pointer select-none font-display font-bold text-primary text-sm">
              <span class="inline-flex h-6 w-6 items-center justify-center rounded-md bg-tertiary/10 text-tertiary text-xs font-bold">B</span>
              Contenido del Email
            </summary>
            <div class="px-5 pb-5 pt-2 space-y-4 border-t border-secondary/10">
              <div>
                <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">
                  Asunto del email <span class="text-red-500">*</span>
                  <span class="ml-1 normal-case font-sans text-[9px] text-secondary/70">(El receptor lo verá en su bandeja)</span>
                </label>
                <input id="es-brand-subject" type="text"
                       x-model="brand.subject" @input="brand.subject = $event.target.value"
                       maxlength="190" placeholder="Ej: Descubre nuestra nueva colección de primavera"
                       class="w-full bg-neutral px-3 py-2.5 rounded-lg text-sm border border-secondary/20 text-primary placeholder-secondary/50 focus:outline-hidden focus:border-tertiary/40">
              </div>
              <div>
                <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">
                  Información principal / mensaje <span class="text-red-500">*</span>
                </label>
                <textarea id="es-brand-message"
                          x-model="brand.message" @input="brand.message = $event.target.value"
                          rows="6" placeholder="Escribe libremente sobre lo que quieres comunicar: oferta, novedad, evento, invitación..."
                          class="w-full bg-neutral px-3 py-2.5 rounded-lg text-sm border border-secondary/20 text-primary placeholder-secondary/50 focus:outline-hidden focus:border-tertiary/40 resize-none"></textarea>
                <p class="label-mono text-[9px] text-tertiary/80 mt-1.5 flex items-start gap-1">
                  <i data-core-icon="sparkles" class="w-3 h-3 mt-0.5 shrink-0"></i>
                  La IA transformará este texto aplicando neuromarketing y copywriting persuasivo, preservando tu objetivo original.
                </p>
              </div>
              <div class="grid grid-cols-2 gap-4">
                <div>
                  <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Tono del mensaje</label>
                  <select x-model="brand.tone" class="w-full bg-neutral px-3 py-2.5 rounded-lg text-sm border border-secondary/20 text-primary focus:outline-hidden focus:border-tertiary/40">
                    <option value="professional">Profesional</option>
                    <option value="friendly">Cercano y amigable</option>
                    <option value="urgent">Urgente</option>
                    <option value="inspirational">Inspiracional</option>
                    <option value="informative">Informativo</option>
                    <option value="luxury">Lujo y exclusividad</option>
                  </select>
                </div>
                <div>
                  <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">URL del sitio web (contexto)</label>
                  <input type="url" x-model="brand.websiteUrl" placeholder="https://tusitio.com"
                         class="w-full bg-neutral px-3 py-2.5 rounded-lg text-sm border border-secondary/20 text-primary placeholder-secondary/50 focus:outline-hidden focus:border-tertiary/40">
                </div>
              </div>
              <div class="grid grid-cols-2 gap-4">
                <div>
                  <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">CTA principal</label>
                  <input type="text" x-model="brand.ctaText" maxlength="120" placeholder="Ej: Reservar ahora"
                         class="w-full bg-neutral px-3 py-2.5 rounded-lg text-sm border border-secondary/20 text-primary placeholder-secondary/50 focus:outline-hidden focus:border-tertiary/40">
                </div>
                <div>
                  <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">URL del CTA</label>
                  <input type="url" x-model="brand.ctaUrl" placeholder="https://..."
                         class="w-full bg-neutral px-3 py-2.5 rounded-lg text-sm border border-secondary/20 text-primary placeholder-secondary/50 focus:outline-hidden focus:border-tertiary/40">
                </div>
              </div>
            </div>
          </details>

          <!-- Section C: Images -->
          <details class="bg-surface border border-secondary/10 rounded-xl overflow-hidden">
            <summary class="flex items-center gap-3 px-5 py-3.5 cursor-pointer select-none font-display font-bold text-primary text-sm">
              <span class="inline-flex h-6 w-6 items-center justify-center rounded-md bg-tertiary/10 text-tertiary text-xs font-bold">C</span>
              Imágenes del Email <span class="ml-auto label-mono text-[9px] text-secondary font-normal">Opcional</span>
            </summary>
            <div class="px-5 pb-5 pt-2 space-y-3 border-t border-secondary/10">
              <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?> flex items-center gap-2">
                <i data-core-icon="image-plus" class="w-4 h-4"></i>
                Subir imágenes (JPG, PNG, WEBP) · Múltiples permitidas
                <input type="file" accept="image/*" multiple class="hidden" @change="handleImagesUpload($event, 'brand')">
              </label>
              <div class="flex flex-wrap gap-3" data-auto-animate="1">
                <template x-for="(img, idx) in brand.images" :key="idx">
                  <div class="relative group rounded-lg overflow-hidden border border-secondary/20 bg-neutral" style="width:96px;height:80px;">
                    <img :src="img.preview" class="w-full h-full object-cover" style="width:100%;height:100%;object-fit:cover;" />
                    <div class="absolute inset-0 bg-black/40 opacity-0 group-hover:opacity-100 transition-opacity flex items-center justify-center">
                      <button @click="brand.images.splice(idx,1)" class="text-white p-1 rounded-full bg-red-500/80 hover:bg-red-600">
                        <i data-core-icon="trash-2" class="w-3.5 h-3.5"></i>
                      </button>
                    </div>
                    <label class="absolute bottom-0 left-0 right-0 bg-black/60 px-1.5 py-1 flex items-center gap-1 cursor-pointer">
                      <input type="checkbox" x-model="img.enhance" class="w-2.5 h-2.5 rounded">
                      <span class="label-mono text-[8px] text-white/90">Mejorar</span>
                    </label>
                  </div>
                </template>
              </div>
            </div>
          </details>

          <!-- Section D: Signature (el formato/estructura vive en la sección compartida de abajo) -->
          <details class="bg-surface border border-secondary/10 rounded-xl overflow-hidden">
            <summary class="flex items-center gap-3 px-5 py-3.5 cursor-pointer select-none font-display font-bold text-primary text-sm">
              <span class="inline-flex h-6 w-6 items-center justify-center rounded-md bg-tertiary/10 text-tertiary text-xs font-bold">D</span>
              Firma HTML <span class="ml-auto label-mono text-[9px] text-secondary font-normal">Opcional</span>
            </summary>
            <div class="px-5 pb-5 pt-2 space-y-3 border-t border-secondary/10">
              <p class="label-mono text-[10px] text-secondary">Pega aquí tu firma HTML corporativa. Se añadirá automáticamente al pie del email.</p>
              <textarea x-model="brand.signature" rows="4" placeholder='<table><tr><td><b>Juan García</b><br>Director · Tu Empresa<br><a href="tel:+34...">+34 600 000 000</a></td></tr></table>'
                        class="w-full bg-neutral px-3 py-2.5 rounded-lg text-xs font-mono border border-secondary/20 text-primary placeholder-secondary/40 focus:outline-hidden focus:border-tertiary/40 resize-none"></textarea>
              <div x-show="brand.signature.length > 0">
                <button @click="brand.showSigPreview = !brand.showSigPreview"
                        class="label-mono text-[10px] text-tertiary hover:text-tertiary/70 transition-colors flex items-center gap-1">
                  <i data-core-icon="eye" class="w-3.5 h-3.5"></i>
                  <span x-text="brand.showSigPreview ? 'Ocultar previsualización' : 'Previsualizar firma'"></span>
                </button>
                <div x-show="brand.showSigPreview" x-transition
                     class="mt-2 p-3 bg-white rounded-lg border border-secondary/20 text-sm"
                     x-html="brand.signature"></div>
              </div>
            </div>
          </details>

        </div>
      </template>

      <!-- ── MODE 2: URL ── -->
      <template x-if="mode === 'url'">
        <div class="space-y-4">
          <div class="bg-surface border border-secondary/10 rounded-xl p-5 space-y-4">
            <h3 class="font-display font-bold text-primary flex items-center gap-2">
              <i data-core-icon="globe" class="w-4 h-4 text-tertiary"></i>
              Configuración desde URL
            </h3>
            <div>
              <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">URL del sitio web <span class="text-red-500">*</span></label>
              <input id="es-url-site" type="url"
                     x-model="url.siteUrl" @input="url.siteUrl = $event.target.value"
                     placeholder="https://www.tusitio.com"
                     class="w-full bg-neutral px-3 py-2.5 rounded-lg text-sm border border-secondary/20 text-primary placeholder-secondary/50 focus:outline-hidden focus:border-tertiary/40">
              <p class="label-mono text-[9px] text-secondary mt-1">La IA analizará tu web para extraer colores, tipografía, tono de marca e imágenes.</p>
            </div>
            <div>
              <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Instrucciones para el email <span class="text-red-500">*</span></label>
              <textarea id="es-url-instructions"
                        x-model="url.instructions" @input="url.instructions = $event.target.value"
                        rows="5"
                        placeholder="Ej: Quiero un email de bienvenida para nuevos clientes, tono amigable, con imagen grande arriba y tres secciones de beneficios. CTA al final para reservar una consulta."
                        class="w-full bg-neutral px-3 py-2.5 rounded-lg text-sm border border-secondary/20 text-primary placeholder-secondary/50 focus:outline-hidden focus:border-tertiary/40 resize-none"></textarea>
            </div>
            <div>
              <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Firma HTML <span class="label-mono text-[9px] text-secondary font-normal">Opcional</span></label>
              <textarea x-model="url.signature" rows="3" placeholder="Pega aquí tu firma HTML..."
                        class="w-full bg-neutral px-3 py-2.5 rounded-lg text-xs font-mono border border-secondary/20 text-primary placeholder-secondary/40 focus:outline-hidden focus:border-tertiary/40 resize-none"></textarea>
            </div>
          </div>
        </div>
      </template>

      <!-- ── MODE 3: IMAGE ── -->
      <template x-if="mode === 'image'">
        <div class="space-y-4">
          <div class="bg-surface border border-secondary/10 rounded-xl p-5 space-y-4">
            <h3 class="font-display font-bold text-primary flex items-center gap-2">
              <i data-core-icon="scan-eye" class="w-4 h-4 text-emerald-500"></i>
              Clonar un diseño de referencia
            </h3>

            <!-- Reference image upload -->
            <div>
              <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Imagen de referencia <span class="text-red-500">*</span></label>
              <template x-if="!img.refPreview">
                <label class="flex flex-col items-center justify-center gap-3 h-36 rounded-xl border-2 border-dashed border-secondary/30 text-secondary hover:border-emerald-500/40 hover:text-emerald-500 cursor-pointer transition-colors">
                  <i data-core-icon="upload" class="w-8 h-8"></i>
                  <span class="label-mono text-[10px]">Subir captura de email de referencia (JPG, PNG)</span>
                  <input type="file" accept="image/*" class="hidden" @change="handleRefImageUpload($event)">
                </label>
              </template>
              <template x-if="img.refPreview">
                <!-- Tamaños inline: el CSS compilado del core en producción no incluye estas utilidades Tailwind -->
                <div class="relative group rounded-xl overflow-hidden border border-secondary/20" style="height:192px;background:#f1f5f9;">
                  <img :src="img.refPreview" class="w-full max-h-48 object-contain" style="width:100%;height:100%;object-fit:contain;" />
                  <div class="absolute inset-0 bg-black/40 opacity-0 group-hover:opacity-100 transition-opacity flex items-center justify-center">
                    <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">
                      Cambiar imagen
                      <input type="file" accept="image/*" class="hidden" @change="handleRefImageUpload($event)">
                    </label>
                  </div>
                </div>
              </template>
            </div>

            <!-- Logo for image mode -->
            <div class="grid grid-cols-2 gap-4">
              <div>
                <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Logo de tu marca <span class="label-mono text-[9px] text-secondary font-normal">Opcional</span></label>
                <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?> flex items-center gap-2">
                  <i data-core-icon="upload" class="w-4 h-4"></i>
                  <span x-text="img.logoPreview ? 'Cambiar logo' : 'Subir logo'"></span>
                  <input type="file" accept="image/*" class="hidden" @change="handleLogoUpload($event, 'image')">
                </label>
                <div x-show="img.logoPreview" class="mt-2 h-10 flex items-center" style="height:40px;">
                  <img :src="img.logoPreview" class="max-h-10 object-contain rounded" style="max-height:40px;max-width:100%;object-fit:contain;" />
                </div>
              </div>
              <div>
                <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Colores de tu marca <span class="label-mono text-[9px] text-secondary font-normal">Opcional</span></label>
                <div class="space-y-1.5" data-auto-animate="1">
                  <template x-for="(color, idx) in img.colors" :key="idx">
                    <div class="flex items-center gap-2">
                      <input type="color" :value="color.hex" @input="color.hex = $event.target.value"
                             class="h-8 w-12 rounded border border-secondary/20 cursor-pointer bg-neutral p-0.5">
                      <input type="text" x-model="color.hex" maxlength="7" class="w-20 bg-neutral px-2 py-1.5 rounded text-xs border border-secondary/20 text-primary font-mono">
                      <button @click="img.colors.splice(idx,1)" class="text-secondary hover:text-red-500">
                        <i data-core-icon="x" class="w-3 h-3"></i>
                      </button>
                    </div>
                  </template>
                </div>
                <button @click="img.colors.push({hex:'#2563eb', name:'Color'})"
                        class="mt-1.5 label-mono text-[10px] text-tertiary hover:text-tertiary/70 flex items-center gap-1">
                  <i data-core-icon="plus" class="w-3 h-3"></i> Añadir color
                </button>
              </div>
            </div>

            <!-- Images to use -->
            <div>
              <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Tus propias imágenes para la plantilla <span class="label-mono text-[9px] font-normal text-secondary">Opcional</span></label>
              <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?> flex items-center gap-2">
                <i data-core-icon="image-plus" class="w-4 h-4"></i>
                Subir imágenes propias para reemplazar las de referencia
                <input type="file" accept="image/*" multiple class="hidden" @change="handleImagesUpload($event, 'image')">
              </label>
              <div class="flex flex-wrap gap-2 mt-2" data-auto-animate="1">
                <template x-for="(im, idx) in img.images" :key="idx">
                  <div class="relative group rounded-lg overflow-hidden border border-secondary/20" style="width:80px;height:64px;">
                    <img :src="im.preview" class="w-full h-full object-cover" style="width:100%;height:100%;object-fit:cover;" />
                    <button @click="img.images.splice(idx,1)"
                            class="absolute top-0.5 right-0.5 bg-red-500 text-white rounded p-0.5 opacity-0 group-hover:opacity-100 transition-opacity">
                      <i data-core-icon="x" class="w-2.5 h-2.5"></i>
                    </button>
                  </div>
                </template>
              </div>
            </div>

            <!-- Text & instructions -->
            <div>
              <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Instrucciones adicionales</label>
              <textarea x-model="img.instructions" rows="3" placeholder="Ej: Mantén la estructura pero cambia colores a mi marca. El texto es sobre nuestra nueva colección de verano."
                        class="w-full bg-neutral px-3 py-2.5 rounded-lg text-sm border border-secondary/20 text-primary placeholder-secondary/50 focus:outline-hidden focus:border-tertiary/40 resize-none"></textarea>
            </div>
            <div>
              <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Texto del email</label>
              <textarea x-model="img.text" rows="4" placeholder="Si lo dejas vacío, la IA generará texto de ejemplo basado en tu marca..."
                        class="w-full bg-neutral px-3 py-2.5 rounded-lg text-sm border border-secondary/20 text-primary placeholder-secondary/50 focus:outline-hidden focus:border-tertiary/40 resize-none"></textarea>
            </div>
            <div>
              <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Firma HTML <span class="label-mono text-[9px] font-normal text-secondary">Opcional</span></label>
              <textarea x-model="img.signature" rows="2" placeholder="Pega aquí tu firma HTML..."
                        class="w-full bg-neutral px-3 py-2.5 rounded-lg text-xs font-mono border border-secondary/20 text-primary placeholder-secondary/40 focus:outline-hidden focus:border-tertiary/40 resize-none"></textarea>
            </div>
          </div>
        </div>
      </template>

      <!-- ── FORMATO Y ESTRUCTURA (compartido por los 3 modos) ── -->
      <details id="es-guide-formato" open class="bg-surface border border-secondary/10 rounded-xl overflow-hidden">
        <summary class="flex items-center gap-3 px-5 py-3.5 cursor-pointer select-none font-display font-bold text-primary text-sm">
          <span class="inline-flex h-6 w-6 items-center justify-center rounded-md bg-tertiary/10 text-tertiary">
            <i data-core-icon="ruler" class="w-3.5 h-3.5"></i>
          </span>
          Formato y estructura
          <span class="ml-auto label-mono text-[9px] text-secondary font-normal normal-case" x-text="formatSummary()"></span>
        </summary>
        <div class="px-5 pb-5 pt-2 space-y-6 border-t border-secondary/10">

          <!-- FORMATO: tamaño con previsualización visual -->
          <div>
            <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Tamaño del email</label>
            <p class="label-mono text-[9px] text-secondary/80 mb-3">Cada tarjeta muestra a escala cómo se verá el email dentro de la pantalla del lector — sin pensar en medidas.</p>
            <div class="grid grid-cols-2 md:grid-cols-3 gap-4" data-auto-animate="1">
              <template x-for="fmt in allFormats()" :key="fmt.key">
                <div @click="design.format = fmt.key"
                     :class="design.format === fmt.key ? 'border-tertiary bg-tertiary/5' : 'border-secondary/20 hover:border-secondary/40'"
                     class="relative cursor-pointer rounded-xl border-2 p-3 transition-colors group">
                  <div x-html="fmtMock(fmt)"></div>
                  <div class="mt-2.5 flex items-start justify-between gap-1">
                    <div class="min-w-0">
                      <p class="label-mono text-[10px] font-bold truncate" :class="design.format === fmt.key ? 'text-tertiary' : 'text-primary'">
                        <span x-text="fmt.label"></span>
                      </p>
                      <p class="label-mono text-[9px] text-secondary mt-1 leading-snug" x-text="fmt.desc"></p>
                      <span x-show="fmt.recommended" class="inline-block mt-1.5 px-1.5 py-0.5 rounded bg-tertiary/15 text-tertiary text-[8px] font-normal label-mono">Recomendado</span>
                    </div>
                    <span class="label-mono text-[8px] text-secondary/70 shrink-0 mt-0.5" x-text="fmt.width + 'px'"></span>
                  </div>
                  <button x-show="fmt.custom" @click.stop="deleteCustomFormat(fmt)"
                          class="absolute top-2 right-2 h-5 w-5 rounded-md bg-surface/90 border border-secondary/20 text-secondary hover:text-red-500 hover:border-red-500/40 flex items-center justify-center opacity-0 group-hover:opacity-100 transition-opacity"
                          title="Eliminar este formato">
                    <i data-core-icon="x" class="w-3 h-3"></i>
                  </button>
                </div>
              </template>

              <!-- Crear formato personalizado -->
              <div x-show="!fmtNew.open" @click="fmtNew.open = true"
                   class="cursor-pointer rounded-xl border-2 border-dashed border-secondary/30 p-3 flex flex-col items-center justify-center gap-2 text-secondary hover:border-tertiary/40 hover:text-tertiary transition-colors" style="min-height:132px;">
                <i data-core-icon="plus" class="w-5 h-5"></i>
                <p class="label-mono text-[10px] font-bold text-center">Crear mi formato</p>
                <p class="label-mono text-[9px] text-center opacity-70">Elige tú la anchura</p>
              </div>
            </div>

            <!-- Creador inline de formato personalizado -->
            <div x-show="fmtNew.open" x-transition class="mt-3 rounded-xl border border-tertiary/30 bg-tertiary/5 p-4 space-y-3">
              <div class="flex items-center justify-between">
                <p class="label-mono text-[10px] text-tertiary uppercase tracking-widest font-bold">Nuevo formato personalizado</p>
                <button @click="fmtNew.open = false" class="text-secondary hover:text-primary"><i data-core-icon="x" class="w-4 h-4"></i></button>
              </div>
              <div class="grid grid-cols-1 md:grid-cols-2 gap-4 items-start">
                <div class="space-y-3">
                  <div>
                    <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Nombre</label>
                    <input type="text" x-model="fmtNew.name" maxlength="80" placeholder="Ej: Catálogo ancho"
                           class="w-full bg-neutral px-3 py-2 rounded-lg text-sm border border-secondary/20 text-primary placeholder-secondary/50 focus:outline-hidden focus:border-tertiary/40">
                  </div>
                  <div>
                    <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">
                      Anchura · <span class="text-primary" x-text="fmtNew.width + 'px — ' + widthHint(fmtNew.width)"></span>
                    </label>
                    <input type="range" min="320" max="900" step="20" x-model.number="fmtNew.width" class="w-full">
                  </div>
                  <p x-show="fmtNew.error !== ''" class="label-mono text-[9px] text-red-500" x-text="fmtNew.error"></p>
                  <button @click="saveCustomFormat()" :disabled="fmtNew.saving"
                          class="<?= htmlspecialchars(ui_button_classes('primary', 'md'), ENT_QUOTES) ?> w-full flex items-center justify-center gap-1.5">
                    <i data-core-icon="check" class="w-3.5 h-3.5"></i>
                    <span x-text="fmtNew.saving ? 'Guardando...' : 'Guardar y usar este formato'"></span>
                  </button>
                </div>
                <div>
                  <p class="label-mono text-[9px] text-secondary mb-1.5 text-center">Así se verá en pantalla</p>
                  <div x-html="fmtMock({width: fmtNew.width, kind: 'std'}, 120)"></div>
                </div>
              </div>
            </div>
          </div>

          <!-- ESTRUCTURA: layout con previsualización visual -->
          <div>
            <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Estructura del contenido</label>
            <p class="label-mono text-[9px] text-secondary/80 mb-3">El dibujo de cada tarjeta representa cómo se ordenarán portada, textos, imágenes y botón.</p>
            <div class="grid grid-cols-2 md:grid-cols-3 gap-4">
              <template x-for="ly in emailLayouts" :key="ly.key">
                <div @click="design.layout = ly.key"
                     :class="design.layout === ly.key ? 'border-tertiary bg-tertiary/5' : 'border-secondary/20 hover:border-secondary/40'"
                     class="cursor-pointer rounded-xl border-2 p-3 transition-colors">
                  <div x-html="layoutMock(ly.key)"></div>
                  <p class="label-mono text-[10px] font-bold mt-2" :class="design.layout === ly.key ? 'text-tertiary' : 'text-primary'" x-text="ly.label"></p>
                  <p class="label-mono text-[9px] text-secondary mt-0.5" x-text="ly.desc"></p>
                </div>
              </template>
            </div>
          </div>

        </div>
      </details>

      <!-- ── GENERATE BUTTON ── -->
      <div class="pt-2 pb-6">
        <button @click="generate()" :disabled="!canGenerate()"
                data-motion-pop="1"
                :class="canGenerate() ? 'bg-tertiary hover:bg-tertiary/90 text-white cursor-pointer' : 'bg-secondary/20 text-secondary cursor-not-allowed'"
                class="w-full py-3.5 rounded-xl font-display font-bold text-base transition-colors flex items-center justify-center gap-3">
          <i data-core-icon="sparkles" class="w-5 h-5"></i>
          <span x-text="genButtonLabel()"></span>
        </button>
      </div>
    </div>

    <!-- Right: Live preview hint panel -->
    <div class="hidden lg:flex w-72 shrink-0 border-l border-secondary/10 bg-surface/50 flex-col items-center justify-center p-6 text-center gap-4">
      <div class="h-16 w-16 rounded-2xl bg-tertiary/10 flex items-center justify-center text-tertiary">
        <i data-core-icon="mail" class="w-8 h-8"></i>
      </div>
      <p class="label-mono text-[10px] text-secondary uppercase tracking-widest">Vista previa</p>
      <p class="text-secondary text-sm leading-relaxed">Tu email generado aparecerá aquí con un editor visual en tiempo real.</p>
      <div class="w-full rounded-xl border border-secondary/10 bg-surface p-4 space-y-2 text-left">
        <div class="h-2.5 w-3/4 rounded bg-secondary/15"></div>
        <div class="h-16 w-full rounded bg-tertiary/10"></div>
        <div class="h-2 w-full rounded bg-secondary/10"></div>
        <div class="h-2 w-4/5 rounded bg-secondary/10"></div>
        <div class="h-2 w-3/5 rounded bg-secondary/10"></div>
        <div class="h-8 w-1/2 mx-auto rounded bg-tertiary/20"></div>
      </div>
    </div>
  </div>

  <!-- ═══════════════════════ STEP: GENERATING ═══════════════════════ -->
  <div x-show="step === 'generating'" x-transition class="flex-1 flex items-center justify-center p-12">
    <div class="w-full max-w-md space-y-8 text-center">
      <div class="relative inline-flex">
        <div class="h-20 w-20 rounded-2xl bg-tertiary/10 flex items-center justify-center text-tertiary animate-pulse">
          <i data-core-icon="sparkles" class="w-10 h-10"></i>
        </div>
      </div>
      <div>
        <h2 class="text-2xl font-display font-bold text-primary mb-1">Generando tu email</h2>
        <p class="text-secondary text-sm">La IA está trabajando en tu plantilla...</p>
      </div>
      <div class="space-y-3">
        <template x-for="(s, idx) in genSteps" :key="idx">
          <div class="flex items-center gap-3 p-3.5 rounded-xl border transition-all"
               :class="{
                 'border-tertiary/30 bg-tertiary/5 text-tertiary': s.active && !s.done,
                 'border-emerald-500/20 bg-emerald-500/5 text-emerald-600': s.done,
                 'border-secondary/10 text-secondary': !s.active && !s.done
               }">
            <div class="h-6 w-6 rounded-full flex items-center justify-center shrink-0"
                 :class="s.done ? 'bg-emerald-500 text-white' : (s.active ? 'bg-tertiary text-white' : 'bg-secondary/15')">
              <template x-if="s.done"><i data-core-icon="check" class="w-3.5 h-3.5"></i></template>
              <template x-if="!s.done && s.active">
                <div class="h-3 w-3 rounded-full bg-white animate-ping"></div>
              </template>
              <template x-if="!s.done && !s.active">
                <div class="h-2 w-2 rounded-full bg-secondary/40"></div>
              </template>
            </div>
            <span class="text-sm font-medium text-left" x-text="s.label"></span>
          </div>
        </template>
      </div>
    </div>
  </div>

  <!-- ═══════════════════════ STEP: COMPARE (Neuromarketing) ═══════════════════════ -->
  <div x-show="step === 'compare'" x-transition class="flex-1 overflow-y-auto p-6">
    <div class="max-w-4xl mx-auto space-y-6">
      <div class="text-center space-y-2">
        <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-tertiary/10 label-mono text-[10px] text-tertiary">
          <i data-core-icon="sparkles" class="w-3.5 h-3.5"></i>
          Motor de Neuromarketing
        </div>
        <h2 class="text-2xl font-display font-bold text-primary">Compara versión original con IA</h2>
        <p class="text-secondary text-sm">Elige qué versión prefieres para cada elemento. Puedes mezclar original e IA.</p>
      </div>

      <!-- Text comparison -->
      <div x-show="neuro.originalText !== ''" class="bg-surface border border-secondary/10 rounded-xl overflow-hidden">
        <div class="px-5 py-3.5 border-b border-secondary/10 flex items-center gap-2">
          <i data-core-icon="align-left" class="w-4 h-4 text-tertiary"></i>
          <h3 class="font-display font-bold text-primary text-sm">Texto principal</h3>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-2 divide-y md:divide-y-0 md:divide-x divide-secondary/10">
          <label :class="!neuro.useTransformed ? 'bg-tertiary/3' : ''"
                 class="p-5 cursor-pointer hover:bg-neutral/50 transition-colors">
            <div class="flex items-start gap-3 mb-3">
              <input type="radio" :value="false" x-model="neuro.useTransformed" class="mt-0.5 accent-tertiary">
              <span class="label-mono text-[10px] text-secondary uppercase tracking-widest">Versión original</span>
            </div>
            <p class="text-sm text-primary leading-relaxed whitespace-pre-line" x-text="neuro.originalText"></p>
          </label>
          <label :class="neuro.useTransformed ? 'bg-tertiary/5 border-l border-tertiary/20' : ''"
                 class="p-5 cursor-pointer hover:bg-tertiary/3 transition-colors">
            <div class="flex items-start gap-3 mb-3">
              <input type="radio" :value="true" x-model="neuro.useTransformed" class="mt-0.5 accent-tertiary">
              <div class="flex items-center gap-2">
                <span class="label-mono text-[10px] text-tertiary uppercase tracking-widest">Versión IA</span>
                <span class="px-1.5 py-0.5 rounded-full bg-tertiary/15 label-mono text-[8px] text-tertiary">Recomendado</span>
              </div>
            </div>
            <p class="text-sm text-primary leading-relaxed whitespace-pre-line" x-text="neuro.transformedText"></p>
          </label>
        </div>
      </div>

      <!-- Subject comparison -->
      <div x-show="neuro.improvedSubject !== '' && neuro.improvedSubject !== neuro.originalSubject"
           class="bg-surface border border-secondary/10 rounded-xl overflow-hidden">
        <div class="px-5 py-3.5 border-b border-secondary/10 flex items-center gap-2">
          <i data-core-icon="mail" class="w-4 h-4 text-tertiary"></i>
          <h3 class="font-display font-bold text-primary text-sm">Asunto del email</h3>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-2 divide-y md:divide-y-0 md:divide-x divide-secondary/10">
          <label class="p-5 cursor-pointer hover:bg-neutral/50 transition-colors">
            <div class="flex items-start gap-3 mb-2">
              <input type="radio" :value="false" x-model="neuro.useImprovedSubject" class="mt-0.5 accent-tertiary">
              <span class="label-mono text-[10px] text-secondary uppercase tracking-widest">Original</span>
            </div>
            <p class="text-sm text-primary font-medium" x-text="neuro.originalSubject"></p>
          </label>
          <label :class="neuro.useImprovedSubject ? 'bg-tertiary/5' : ''" class="p-5 cursor-pointer hover:bg-tertiary/3 transition-colors">
            <div class="flex items-start gap-3 mb-2">
              <input type="radio" :value="true" x-model="neuro.useImprovedSubject" class="mt-0.5 accent-tertiary">
              <div class="flex items-center gap-2">
                <span class="label-mono text-[10px] text-tertiary uppercase tracking-widest">Mejorado por IA</span>
                <span class="px-1.5 py-0.5 rounded-full bg-tertiary/15 label-mono text-[8px] text-tertiary">+Aperturas</span>
              </div>
            </div>
            <p class="text-sm text-primary font-medium" x-text="neuro.improvedSubject"></p>
          </label>
        </div>
      </div>

      <!-- CTA comparison -->
      <div x-show="neuro.improvedCta !== '' && neuro.originalCta !== neuro.improvedCta"
           class="bg-surface border border-secondary/10 rounded-xl overflow-hidden">
        <div class="px-5 py-3.5 border-b border-secondary/10 flex items-center gap-2">
          <i data-core-icon="mouse-pointer" class="w-4 h-4 text-tertiary"></i>
          <h3 class="font-display font-bold text-primary text-sm">CTA (llamada a la acción)</h3>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-2 divide-y md:divide-y-0 md:divide-x divide-secondary/10">
          <label class="p-5 cursor-pointer hover:bg-neutral/50 transition-colors flex items-center gap-3">
            <input type="radio" :value="false" x-model="neuro.useImprovedCta" class="accent-tertiary">
            <div>
              <p class="label-mono text-[10px] text-secondary uppercase tracking-widest mb-1">Original</p>
              <p class="text-sm text-primary font-semibold" x-text="neuro.originalCta || '(sin CTA)'"></p>
            </div>
          </label>
          <label :class="neuro.useImprovedCta ? 'bg-tertiary/5' : ''" class="p-5 cursor-pointer hover:bg-tertiary/3 transition-colors flex items-center gap-3">
            <input type="radio" :value="true" x-model="neuro.useImprovedCta" class="accent-tertiary">
            <div>
              <div class="flex items-center gap-2 mb-1">
                <span class="label-mono text-[10px] text-tertiary uppercase tracking-widest">Optimizado por IA</span>
                <span class="px-1.5 py-0.5 rounded-full bg-tertiary/15 label-mono text-[8px] text-tertiary">+Conversión</span>
              </div>
              <p class="text-sm text-primary font-semibold" x-text="neuro.improvedCta"></p>
            </div>
          </label>
        </div>
      </div>

      <div class="flex justify-center gap-3 pb-4">
        <button @click="step = 'form'" class="px-6 py-2.5 rounded-xl border border-secondary/20 label-mono text-[10px] text-secondary hover:border-secondary/40 transition-colors">
          ← Volver a editar
        </button>
        <button @click="step = 'editor'; $nextTick(() => updatePreview())" data-motion-pop="1"
                class="px-8 py-2.5 rounded-xl bg-tertiary text-white label-mono text-[10px] hover:bg-tertiary/90 transition-colors flex items-center gap-2">
          <i data-core-icon="edit-3" class="w-3.5 h-3.5"></i>
          Abrir editor →
        </button>
      </div>
    </div>
  </div>

  <!-- ═══════════════════════ STEP: EDITOR ═══════════════════════ -->
  <div x-show="step === 'editor'" x-transition class="flex-1 flex overflow-hidden" style="min-height:0;">

    <!-- Left: Tools Panel -->
    <div data-core-pines-tabs="1" data-core-pines-tabs-variant="line" x-effect="window.CorePines && window.CorePines.activateTab(Array.from($el.querySelectorAll('[data-editor-tab]')).find(tab => tab.dataset.editorTab === editorTab))" class="w-72 shrink-0 border-r border-secondary/10 bg-surface flex flex-col overflow-hidden core-pines-tabs">
      <!-- Tool tabs -->
      <div id="es-guide-editor-tabs" class="shrink-0">
        <nav class="core-pines-tabs__list" role="tablist" aria-label="Herramientas del editor">
        <button id="es-editor-tab-select" type="button" role="tab" aria-controls="es-editor-panel-select" aria-selected="false" tabindex="-1" data-core-pines-tab-trigger="1" data-editor-tab="select" @click="editorTab = 'select'"
                class="core-pines-tabs__trigger ui-selectable ui-selectable--tab flex-1 py-2.5 label-mono text-[10px] flex items-center justify-center gap-1.5">
          <i data-core-icon="mouse-pointer" class="w-3.5 h-3.5"></i> Selección
        </button>
        <button id="es-editor-tab-design" type="button" role="tab" aria-controls="es-editor-panel-design" aria-selected="true" tabindex="0" data-core-pines-tab-trigger="1" data-editor-tab="design" @click="editorTab = 'design'"
                class="core-pines-tabs__trigger ui-selectable ui-selectable--tab is-active flex-1 py-2.5 label-mono text-[10px] flex items-center justify-center gap-1.5">
          <i data-core-icon="palette" class="w-3.5 h-3.5"></i> Diseño
        </button>
        <button id="es-editor-tab-blocks" type="button" role="tab" aria-controls="es-editor-panel-blocks" aria-selected="false" tabindex="-1" data-core-pines-tab-trigger="1" data-editor-tab="blocks" @click="editorTab = 'blocks'"
                class="core-pines-tabs__trigger ui-selectable ui-selectable--tab flex-1 py-2.5 label-mono text-[10px] flex items-center justify-center gap-1.5">
          <i data-core-icon="layout-grid" class="w-3.5 h-3.5"></i> Bloques
        </button>
        <button id="es-editor-tab-edit" type="button" role="tab" aria-controls="es-editor-panel-edit" aria-selected="false" tabindex="-1" data-core-pines-tab-trigger="1" data-editor-tab="edit" @click="editorTab = 'edit'"
                class="core-pines-tabs__trigger ui-selectable ui-selectable--tab flex-1 py-2.5 label-mono text-[10px] flex items-center justify-center gap-1.5">
          <i data-core-icon="type" class="w-3.5 h-3.5"></i> Texto
        </button>
        </nav>
      </div>

      <div class="flex-1 overflow-y-auto p-4 space-y-4">

        <!-- SELECTION TAB -->
        <section id="es-editor-panel-select" data-editor-panel="select" role="tabpanel" aria-labelledby="es-editor-tab-select" data-core-pines-tabs-panel="1" tabindex="0" hidden>
        <template x-if="editorTab === 'select'">
          <div class="space-y-4">
            <template x-if="!sel.active">
              <div class="text-center py-10 space-y-3">
                <span class="inline-flex h-12 w-12 items-center justify-center rounded-xl bg-tertiary/10 text-tertiary">
                  <i data-core-icon="mouse-pointer" class="w-5 h-5"></i>
                </span>
                <p class="label-mono text-[10px] text-secondary leading-relaxed px-2">Haz clic sobre cualquier texto, botón, imagen o sección del email para editarlo aquí. Doble clic para editar texto directamente.</p>
              </div>
            </template>
            <template x-if="sel.active">
              <div class="space-y-4">
                <div class="flex items-center justify-between">
                  <span class="px-2 py-1 rounded-md bg-tertiary/10 text-tertiary label-mono text-[9px] uppercase tracking-widest" x-text="selTypeLabel()"></span>
                  <button @click="deselect()" class="text-secondary hover:text-primary transition-colors" title="Quitar selección">
                    <i data-core-icon="x" class="w-4 h-4"></i>
                  </button>
                </div>

                <!-- TEXTO -->
                <template x-if="sel.type === 'text'">
                  <div class="space-y-3">
                    <div>
                      <label for="es-selection-text" class="<?= s(ui_field_label_classes()) ?>">Texto</label>
                      <textarea id="es-selection-text" x-model="sel.text" @input="applySelText()" rows="4"
                                class="<?= s(ui_field_classes('textarea')) ?>"></textarea>
                      <p class="label-mono text-[9px] text-secondary mt-1">O escribe directamente sobre el email (doble clic).</p>
                    </div>
                    <div>
                      <label for="es-selection-font" class="<?= s(ui_field_label_classes('sm')) ?>">Fuente</label>
                      <select id="es-selection-font" x-model="sel.fontFamily" @change="applySelFont()"
                              class="<?= s(ui_field_classes('select', 'sm')) ?>">
                        <option value="Arial, Helvetica, sans-serif">Arial</option>
                        <option value="Georgia, serif">Georgia</option>
                        <option value="'Trebuchet MS', sans-serif">Trebuchet MS</option>
                        <option value="Verdana, sans-serif">Verdana</option>
                        <option value="Tahoma, sans-serif">Tahoma</option>
                        <option value="'Courier New', monospace">Courier New</option>
                      </select>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                      <div>
                        <label for="es-selection-color" class="<?= s(ui_field_label_classes('sm')) ?>">Color</label>
                        <!-- El selector de color conserva su altura; el color visible es dato del email, no piel local. -->
                        <input type="color" :value="sel.color" @input="sel.color = $event.target.value; applySelStyle('color', sel.color)"
                               id="es-selection-color" class="<?= s(ui_field_classes('color', 'sm')) ?> h-9">
                      </div>
                      <div>
                        <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Tamaño <span class="text-primary" x-text="sel.fontSize + 'px'"></span></label>
                        <input type="range" min="11" max="48" x-model.number="sel.fontSize" @input="applySelStyle('fontSize', sel.fontSize + 'px')" class="w-full" style="margin-top:10px;">
                      </div>
                    </div>
                    <div>
                      <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Interlineado <span class="text-primary" x-text="sel.lineHeight"></span></label>
                      <input type="range" min="1.2" max="2.5" step="0.1" x-model.number="sel.lineHeight" @input="applySelStyle('lineHeight', sel.lineHeight)" class="w-full">
                    </div>
                    <div role="group" aria-label="Alineación y énfasis del texto" class="flex gap-1.5">
                      <button type="button" @click="applySelAlign('left')" :aria-pressed="sel.align === 'left'"
                              class="<?= s(ui_button_classes('secondary', 'sm', true)) ?> <?= s(ui_selectable_classes('toggle')) ?> flex-1" title="Alinear izquierda" aria-label="Alinear izquierda">
                        <i data-core-icon="align-left" class="w-3.5 h-3.5"></i>
                      </button>
                      <button type="button" @click="applySelAlign('center')" :aria-pressed="sel.align === 'center'"
                              class="<?= s(ui_button_classes('secondary', 'sm', true)) ?> <?= s(ui_selectable_classes('toggle')) ?> flex-1" title="Centrar" aria-label="Centrar">
                        <i data-core-icon="align-center" class="w-3.5 h-3.5"></i>
                      </button>
                      <button type="button" @click="applySelAlign('right')" :aria-pressed="sel.align === 'right'"
                              class="<?= s(ui_button_classes('secondary', 'sm', true)) ?> <?= s(ui_selectable_classes('toggle')) ?> flex-1" title="Alinear derecha" aria-label="Alinear derecha">
                        <i data-core-icon="align-right" class="w-3.5 h-3.5"></i>
                      </button>
                      <button type="button" @click="toggleSelBold()" :aria-pressed="sel.bold"
                              class="<?= s(ui_button_classes('secondary', 'sm', true)) ?> <?= s(ui_selectable_classes('toggle')) ?> flex-1" title="Negrita" aria-label="Negrita">
                        <i data-core-icon="bold" class="w-3.5 h-3.5"></i>
                      </button>
                    </div>
                    <hr class="border-secondary/10">
                    <div class="space-y-2">
                      <label for="es-selection-ai-instruction" class="<?= s(ui_field_label_classes('sm')) ?>">Reescribir con IA</label>
                      <input id="es-selection-ai-instruction" type="text" x-model="sel.aiInstruction" placeholder="Ej: más corto y persuasivo"
                             class="<?= s(ui_field_classes('text', 'sm')) ?>">
                      <button @click="rewriteSelection()" :disabled="sel.aiLoading"
                              class="<?= htmlspecialchars(ui_button_classes('primary', 'md'), ENT_QUOTES) ?> w-full flex items-center justify-center gap-1.5">
                        <i data-core-icon="sparkles" class="w-3.5 h-3.5"></i>
                        <span x-text="sel.aiLoading ? 'Reescribiendo...' : 'Reescribir este texto'"></span>
                      </button>
                      <p x-show="sel.aiError !== ''" class="label-mono text-[9px] text-red-500" x-text="sel.aiError"></p>
                    </div>
                  </div>
                </template>

                <!-- BOTÓN / CTA -->
                <template x-if="sel.type === 'cta'">
                  <div class="space-y-3">
                    <div>
                      <label for="es-cta-text" class="<?= s(ui_field_label_classes()) ?>">Texto del botón</label>
                      <input id="es-cta-text" type="text" x-model="sel.text" @input="applySelText()"
                             class="<?= s(ui_field_classes('text')) ?>">
                    </div>
                    <div>
                      <label for="es-cta-href" class="<?= s(ui_field_label_classes()) ?>">Enlace (URL)</label>
                      <input id="es-cta-href" type="text" x-model="sel.href" @input="applySelHref()" placeholder="https://..."
                             class="<?= s(ui_field_classes('text')) ?>">
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                      <div>
                        <label for="es-cta-background" class="<?= s(ui_field_label_classes('sm')) ?>">Fondo</label>
                        <input type="color" :value="sel.bgColor" @input="sel.bgColor = $event.target.value; applySelStyle('background', sel.bgColor)"
                               id="es-cta-background" class="<?= s(ui_field_classes('color', 'sm')) ?> h-9">
                      </div>
                      <div>
                        <label for="es-cta-foreground" class="<?= s(ui_field_label_classes('sm')) ?>">Texto</label>
                        <input type="color" :value="sel.color" @input="sel.color = $event.target.value; applySelStyle('color', sel.color)"
                               id="es-cta-foreground" class="<?= s(ui_field_classes('color', 'sm')) ?> h-9">
                      </div>
                    </div>
                    <div>
                      <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Redondeo <span class="text-primary" x-text="sel.radius + 'px'"></span></label>
                      <input type="range" min="0" max="32" x-model.number="sel.radius" @input="applySelStyle('borderRadius', sel.radius + 'px')" class="w-full">
                    </div>
                    <div>
                      <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Tamaño fuente <span class="text-primary" x-text="sel.fontSize + 'px'"></span></label>
                      <input type="range" min="11" max="24" x-model.number="sel.fontSize" @input="applySelStyle('fontSize', sel.fontSize + 'px')" class="w-full">
                    </div>
                  </div>
                </template>

                <!-- IMAGEN -->
                <template x-if="sel.type === 'image'">
                  <div class="space-y-3">
                    <div class="rounded-lg overflow-hidden border border-secondary/20 bg-neutral flex items-center justify-center" style="height:110px;">
                      <img :src="sel.imgSrc" style="max-width:100%;max-height:110px;object-fit:contain;">
                    </div>
                    <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?> w-full flex items-center justify-center gap-2">
                      <i data-core-icon="image-plus" class="w-4 h-4"></i> Subir / cambiar foto
                      <input type="file" accept="image/*" class="hidden" @change="replaceSelImage($event)">
                    </label>
                    <div>
                      <label for="es-image-href" class="<?= s(ui_field_label_classes()) ?>">Enlace URL de la imagen</label>
                      <input id="es-image-href" type="text" x-model="sel.imgHref" @input="applySelImgHref()" placeholder="https://... (al hacer clic)"
                             class="<?= s(ui_field_classes('text')) ?>">
                    </div>
                    <div>
                      <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Ancho <span class="text-primary" x-text="sel.widthPct + '%'"></span></label>
                      <input type="range" min="20" max="100" x-model.number="sel.widthPct" @input="applySelStyle('width', sel.widthPct + '%')" class="w-full">
                    </div>
                    <div>
                      <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Redondeo <span class="text-primary" x-text="sel.radius + 'px'"></span></label>
                      <input type="range" min="0" max="32" x-model.number="sel.radius" @input="applySelStyle('borderRadius', sel.radius + 'px')" class="w-full">
                    </div>
                    <div>
                      <label for="es-image-alt" class="<?= s(ui_field_label_classes()) ?>">Texto alternativo</label>
                      <input id="es-image-alt" type="text" x-model="sel.alt" @input="applySelAlt()" placeholder="Descripción de la imagen"
                             class="<?= s(ui_field_classes('text')) ?>">
                    </div>
                  </div>
                </template>

                <!-- SECCIÓN — siempre visible cuando hay selección -->
                <div class="pt-3 border-t border-secondary/10 space-y-3">
                  <p class="label-mono text-[10px] text-secondary uppercase tracking-widest">Fondo de sección</p>

                  <!-- Toggle color/imagen -->
                  <div role="radiogroup" aria-label="Tipo de fondo de sección" class="flex gap-2">
                    <label :data-selected="sel.bgSectionType === 'color'" class="<?= s(ui_selectable_classes('toggle')) ?> flex-1 flex items-center justify-center gap-1.5 py-2 rounded-lg border cursor-pointer label-mono text-[10px] focus-within:ring-2 focus-within:ring-tertiary/50">
                      <input type="radio" name="es-bg-section-type" value="color" x-model="sel.bgSectionType" class="sr-only">
                      <i data-core-icon="palette" class="w-3 h-3"></i> Color
                    </label>
                    <label :data-selected="sel.bgSectionType === 'image'" class="<?= s(ui_selectable_classes('toggle')) ?> flex-1 flex items-center justify-center gap-1.5 py-2 rounded-lg border cursor-pointer label-mono text-[10px] focus-within:ring-2 focus-within:ring-tertiary/50">
                      <input type="radio" name="es-bg-section-type" value="image" x-model="sel.bgSectionType" class="sr-only">
                      <i data-core-icon="image" class="w-3 h-3"></i> Imagen
                    </label>
                  </div>

                  <!-- Color sólido -->
                  <div x-show="sel.bgSectionType === 'color'">
                    <input id="es-section-bg-color" type="color" aria-label="Color de sección" :value="sel.bgSection"
                           @input="sel.bgSection = $event.target.value; applySectionBg(sel.bgSection)"
                           class="<?= s(ui_field_classes('color', 'sm')) ?> h-9">
                  </div>

                  <!-- Imagen de fondo -->
                  <div x-show="sel.bgSectionType === 'image'" class="space-y-2">
                    <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?> w-full flex items-center justify-center gap-2">
                      <i data-core-icon="upload" class="w-3.5 h-3.5"></i>
                      <span x-text="sel.bgSectionImage ? 'Cambiar imagen' : 'Subir imagen de fondo'"></span>
                      <input type="file" accept="image/jpeg,image/png,image/webp,image/gif" class="hidden" @change="uploadSectionBgImage($event)">
                    </label>
                    <div>
                      <label for="es-section-bg-image-url" class="<?= s(ui_field_label_classes('sm')) ?>">URL de imagen de fondo</label>
                      <input id="es-section-bg-image-url" type="text" x-model="sel.bgSectionImage" @input="applySectionBgImage()" placeholder="https://..."
                             class="<?= s(ui_field_classes('text', 'sm')) ?>">
                    </div>
                    <div class="grid grid-cols-2 gap-2">
                      <div>
                        <label for="es-section-bg-position" class="<?= s(ui_field_label_classes('sm')) ?>">Posición</label>
                        <select id="es-section-bg-position" data-core-select data-core-select-engine="native" data-core-select-search="false" x-model="sel.bgSectionPos" @change="applySectionBgImage()" class="<?= s(ui_field_classes('select', 'sm')) ?>">
                          <option value="center center">Centro</option>
                          <option value="top center">Arriba</option>
                          <option value="bottom center">Abajo</option>
                          <option value="center left">Izquierda</option>
                          <option value="center right">Derecha</option>
                        </select>
                      </div>
                      <div>
                        <label for="es-section-bg-size" class="<?= s(ui_field_label_classes('sm')) ?>">Tamaño</label>
                        <select id="es-section-bg-size" data-core-select data-core-select-engine="native" data-core-select-search="false" x-model="sel.bgSectionSize" @change="applySectionBgImage()" class="<?= s(ui_field_classes('select', 'sm')) ?>">
                          <option value="cover">Cubrir todo</option>
                          <option value="contain">Contener</option>
                          <option value="auto">Original</option>
                        </select>
                      </div>
                    </div>
                    <label class="flex items-center gap-2 cursor-pointer">
                      <input id="es-section-bg-repeat" type="checkbox" x-model="sel.bgSectionRepeat" @change="applySectionBgImage()" class="<?= s(ui_field_classes('choice', 'sm')) ?>">
                      <span class="label-mono text-[10px] text-secondary">Repetir imagen</span>
                    </label>
                  </div>

                  <!-- Padding interior -->
                  <p class="label-mono text-[10px] text-secondary uppercase tracking-widest mt-1">Padding interior</p>
                  <div class="grid grid-cols-2 gap-2">
                    <div>
                      <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Vertical <span class="text-primary" x-text="sel.paddingV + 'px'"></span></label>
                      <input type="range" min="0" max="80" x-model.number="sel.paddingV" @input="applySectionPadding()" class="w-full">
                    </div>
                    <div>
                      <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Horizontal <span class="text-primary" x-text="sel.paddingH + 'px'"></span></label>
                      <input type="range" min="0" max="80" x-model.number="sel.paddingH" @input="applySectionPadding()" class="w-full">
                    </div>
                  </div>

                  <!-- Mover / duplicar / eliminar -->
                  <div class="grid grid-cols-4 gap-1.5 pt-1">
                    <button @click="moveSection(-1)" class="<?= htmlspecialchars(ui_button_classes('secondary', 'md'), ENT_QUOTES) ?> flex items-center justify-center" title="Subir sección">
                      <i data-core-icon="arrow-up" class="w-3.5 h-3.5"></i>
                    </button>
                    <button @click="moveSection(1)" class="<?= htmlspecialchars(ui_button_classes('secondary', 'md'), ENT_QUOTES) ?> flex items-center justify-center" title="Bajar sección">
                      <i data-core-icon="arrow-down" class="w-3.5 h-3.5"></i>
                    </button>
                    <button @click="duplicateSection()" class="<?= htmlspecialchars(ui_button_classes('secondary', 'md'), ENT_QUOTES) ?> flex items-center justify-center" title="Duplicar sección">
                      <i data-core-icon="copy" class="w-3.5 h-3.5"></i>
                    </button>
                    <button @click="deleteSection()" class="<?= htmlspecialchars(ui_button_classes('secondary', 'md'), ENT_QUOTES) ?> flex items-center justify-center" title="Eliminar sección">
                      <i data-core-icon="trash-2" class="w-3.5 h-3.5"></i>
                    </button>
                  </div>
                </div>
              </div>
            </template>
          </div>
        </template>
        </section>

        <!-- DESIGN TAB -->
        <section id="es-editor-panel-design" data-editor-panel="design" role="tabpanel" aria-labelledby="es-editor-tab-design" data-core-pines-tabs-panel="1" tabindex="0">
        <template x-if="editorTab === 'design'">
          <div class="space-y-5">
            <div>
              <p class="label-mono text-[10px] text-secondary uppercase tracking-widest mb-3">Paleta de colores</p>
              <div class="space-y-3">
                <template x-for="(color, idx) in editorColors" :key="idx">
                  <div class="flex items-center gap-2.5">
                    <input type="color" :value="color.hex"
                           @change="applyColorChange(color.hex, $event.target.value, idx)"
                           class="h-9 w-14 rounded-lg border border-secondary/20 cursor-pointer bg-neutral p-0.5">
                    <div class="flex-1">
                      <p class="label-mono text-[10px] text-primary font-medium" x-text="color.name || 'Color ' + (idx+1)"></p>
                      <p class="label-mono text-[9px] text-secondary font-mono uppercase" x-text="color.hex"></p>
                    </div>
                  </div>
                </template>
              </div>
            </div>
            <hr class="border-secondary/10">
            <div>
              <p class="label-mono text-[10px] text-secondary uppercase tracking-widest mb-2">Tipografía</p>
              <select x-model="editorFont" @change="applyFontChange()" class="w-full bg-neutral px-3 py-2 rounded-lg text-sm border border-secondary/20 text-primary focus:outline-hidden focus:border-tertiary/40">
                <option value="Arial, Helvetica, sans-serif">Arial (recomendado)</option>
                <option value="Georgia, serif">Georgia</option>
                <option value="'Trebuchet MS', sans-serif">Trebuchet MS</option>
                <option value="Verdana, sans-serif">Verdana</option>
                <option value="Tahoma, sans-serif">Tahoma</option>
              </select>
            </div>
            <hr class="border-secondary/10">
            <div class="space-y-3">
              <p class="label-mono text-[10px] text-secondary uppercase tracking-widest">Adaptar estilo desde logo o firma</p>
              <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?> w-full flex items-center justify-center gap-2">
                <i data-core-icon="upload" class="w-4 h-4"></i>
                <span x-text="extract.logoPreview ? 'Cambiar logo' : 'Subir logo (extrae sus colores)'"></span>
                <input type="file" accept="image/*" class="hidden" @change="extractFromLogoFile($event)">
              </label>
              <div x-show="extract.logoPreview" class="flex items-center justify-center bg-neutral rounded-lg p-2" style="height:48px;">
                <img :src="extract.logoPreview" style="max-height:36px;max-width:100%;object-fit:contain;" class="rounded">
              </div>
              <textarea x-model="extract.sigHtml" rows="3" placeholder="O pega aquí tu firma HTML para copiar sus colores y estilo..."
                        class="w-full bg-neutral px-3 py-2 rounded-lg text-xs border border-secondary/20 text-primary placeholder-secondary/40 focus:outline-hidden focus:border-tertiary/40 resize-none font-mono"></textarea>
              <button x-show="currentSignature() !== '' && extract.sigHtml.trim() === ''" @click="extract.sigHtml = currentSignature(); extractFromSignature()"
                      class="<?= htmlspecialchars(ui_button_classes('secondary', 'md'), ENT_QUOTES) ?> w-full">
                Usar la firma del formulario
              </button>
              <button @click="extractFromSignature()" x-show="extract.sigHtml.trim() !== ''"
                      class="<?= htmlspecialchars(ui_button_classes('secondary', 'md'), ENT_QUOTES) ?> w-full flex items-center justify-center gap-1.5">
                <i data-core-icon="pipette" class="w-3.5 h-3.5"></i> Extraer estilo de la firma
              </button>
              <template x-if="extract.colors.length > 0">
                <div class="space-y-2">
                  <div class="flex gap-1.5">
                    <template x-for="c in extract.colors" :key="c">
                      <span class="h-7 flex-1 rounded-md border border-secondary/20" :style="'background:' + c" :title="c"></span>
                    </template>
                  </div>
                  <p x-show="extract.font !== ''" class="label-mono text-[9px] text-secondary">Tipografía detectada: <span class="text-primary" x-text="extract.font"></span></p>
                  <button @click="applyExtractedPalette()"
                          class="<?= htmlspecialchars(ui_button_classes('primary', 'md'), ENT_QUOTES) ?> w-full flex items-center justify-center gap-1.5">
                    <i data-core-icon="paintbrush" class="w-3.5 h-3.5"></i> Aplicar colores al email
                  </button>
                  <button x-show="extract.font !== ''" @click="editorFont = extract.font; applyFontChange()"
                          class="<?= htmlspecialchars(ui_button_classes('secondary', 'md'), ENT_QUOTES) ?> w-full">
                    Aplicar tipografía detectada
                  </button>
                  <button x-show="extract.sigHtml.trim() !== ''" @click="insertSignatureBlock()"
                          class="<?= htmlspecialchars(ui_button_classes('secondary', 'md'), ENT_QUOTES) ?> w-full">
                    Insertar firma al pie del email
                  </button>
                  <p x-show="extract.applied" class="label-mono text-[9px] text-emerald-600 flex items-center gap-1"><i data-core-icon="check-circle" class="w-3 h-3"></i> Estilo aplicado</p>
                </div>
              </template>
            </div>
          </div>
        </template>
        </section>

        <!-- BLOCKS TAB -->
        <section id="es-editor-panel-blocks" data-editor-panel="blocks" role="tabpanel" aria-labelledby="es-editor-tab-blocks" data-core-pines-tabs-panel="1" tabindex="0" hidden>
        <template x-if="editorTab === 'blocks'">
          <div class="space-y-3">
            <p class="label-mono text-[10px] text-secondary uppercase tracking-widest">Insertar elemento rápido</p>
            <!-- Quick-add buttons -->
            <div class="grid grid-cols-3 gap-2">
              <button @click="insertBlock('text')" draggable="true"
                      @dragstart="$event.dataTransfer.setData('es-block','text')"
                      class="flex flex-col items-center gap-1.5 p-3 rounded-xl border border-secondary/20 bg-neutral/50 hover:border-tertiary/30 hover:bg-tertiary/5 transition-colors cursor-grab">
                <i data-core-icon="type" class="w-5 h-5 text-tertiary"></i>
                <span class="label-mono text-[9px] text-primary font-medium">+ Texto</span>
              </button>
              <button @click="insertBlock('image')" draggable="true"
                      @dragstart="$event.dataTransfer.setData('es-block','image')"
                      class="flex flex-col items-center gap-1.5 p-3 rounded-xl border border-secondary/20 bg-neutral/50 hover:border-tertiary/30 hover:bg-tertiary/5 transition-colors cursor-grab">
                <i data-core-icon="image" class="w-5 h-5 text-blue-500"></i>
                <span class="label-mono text-[9px] text-primary font-medium">+ Imagen</span>
              </button>
              <button @click="showIconPicker = true"
                      class="flex flex-col items-center gap-1.5 p-3 rounded-xl border border-secondary/20 bg-neutral/50 hover:border-tertiary/30 hover:bg-tertiary/5 transition-colors">
                <i data-core-icon="smile" class="w-5 h-5 text-emerald-500"></i>
                <span class="label-mono text-[9px] text-primary font-medium">+ Icono</span>
              </button>
            </div>
            <hr class="border-secondary/10">
            <p class="label-mono text-[9px] text-secondary leading-relaxed">Haz clic para insertar al final o <strong class="text-primary">arrastra</strong> al email para posicionar.</p>
            <template x-for="block in blockLibrary" :key="block.id">
              <button @click="insertBlock(block.id)"
                      draggable="true"
                      @dragstart="$event.dataTransfer.setData('es-block', block.id)"
                      class="<?= htmlspecialchars(ui_button_classes('secondary', 'md', true), ENT_QUOTES) ?> w-full flex items-center gap-3 cursor-grab">
                <span class="inline-flex h-8 w-8 items-center justify-center rounded-md bg-surface text-secondary shrink-0">
                  <i :data-core-icon="block.icon" class="w-4 h-4"></i>
                </span>
                <div>
                  <p class="label-mono text-[10px] text-primary font-medium" x-text="block.label"></p>
                  <p class="label-mono text-[9px] text-secondary" x-text="block.desc"></p>
                </div>
              </button>
            </template>
          </div>
        </template>
        </section>

        <!-- EDIT TEXT TAB -->
        <section id="es-editor-panel-edit" data-editor-panel="edit" role="tabpanel" aria-labelledby="es-editor-tab-edit" data-core-pines-tabs-panel="1" tabindex="0" hidden>
        <template x-if="editorTab === 'edit'">
          <div class="space-y-4">
            <p class="label-mono text-[10px] text-secondary uppercase tracking-widest">Reescribir con IA</p>
            <textarea x-model="rewriteOriginal" rows="4" placeholder="Pega aquí el texto que quieres mejorar..."
                      class="w-full bg-neutral px-3 py-2.5 rounded-lg text-sm border border-secondary/20 text-primary placeholder-secondary/40 focus:outline-hidden focus:border-tertiary/40 resize-none"></textarea>
            <textarea x-model="rewriteInstruction" rows="2" placeholder="Instrucción: ej. 'Más corto y urgente', 'Más formal', 'Añadir beneficios'..."
                      class="w-full bg-neutral px-3 py-2.5 rounded-lg text-sm border border-secondary/20 text-primary placeholder-secondary/40 focus:outline-hidden focus:border-tertiary/40 resize-none"></textarea>
            <button @click="rewriteText()" :disabled="rewriteLoading"
                    class="<?= htmlspecialchars(ui_button_classes('primary', 'md'), ENT_QUOTES) ?> w-full flex items-center justify-center gap-1.5">
              <i data-core-icon="sparkles" class="w-3.5 h-3.5"></i>
              <span x-text="rewriteLoading ? 'Reescribiendo...' : 'Reescribir con IA'"></span>
            </button>
            <p x-show="rewriteError !== ''" class="label-mono text-[9px] text-red-500" x-text="rewriteError"></p>
            <div x-show="rewriteResult !== ''" x-transition class="space-y-2">
              <p class="label-mono text-[9px] text-tertiary uppercase tracking-widest">Resultado:</p>
              <div class="bg-tertiary/5 border border-tertiary/20 rounded-lg p-3 text-sm text-primary leading-relaxed" x-text="rewriteResult"></div>
              <button @click="navigator.clipboard.writeText(rewriteResult); showCopySuccess = true; setTimeout(()=>showCopySuccess=false, 2000)"
                      class="w-full py-2 rounded-lg border border-secondary/20 label-mono text-[10px] text-secondary hover:border-tertiary/30 hover:text-tertiary transition-colors flex items-center justify-center gap-1.5">
                <i data-core-icon="copy" class="w-3.5 h-3.5"></i> Copiar texto mejorado
              </button>
            </div>
          </div>
        </template>
        </section>

      </div>
    </div>

    <!-- Center: Email Preview -->
    <div class="flex-1 flex flex-col overflow-hidden bg-neutral/30">
      <!-- Preview toolbar -->
      <div id="es-guide-preview" class="flex items-center justify-between px-4 py-2.5 border-b border-secondary/10 bg-surface shrink-0">
        <div role="group" aria-label="Tamaño de previsualización" class="flex items-center gap-1 bg-neutral rounded-lg p-1">
          <button type="button" data-view-mode="desktop" @click="viewMode = 'desktop'" :aria-pressed="viewMode === 'desktop'"
                  class="<?= s(ui_button_classes('secondary', 'sm')) ?> <?= s(ui_selectable_classes('toggle')) ?> flex">
            <i data-core-icon="monitor" class="w-3.5 h-3.5"></i> Escritorio
          </button>
          <button type="button" data-view-mode="tablet" @click="viewMode = 'tablet'" :aria-pressed="viewMode === 'tablet'"
                  class="<?= s(ui_button_classes('secondary', 'sm')) ?> <?= s(ui_selectable_classes('toggle')) ?> flex">
            <i data-core-icon="tablet" class="w-3.5 h-3.5"></i> Tablet
          </button>
          <button type="button" data-view-mode="mobile" @click="viewMode = 'mobile'" :aria-pressed="viewMode === 'mobile'"
                  class="<?= s(ui_button_classes('secondary', 'sm')) ?> <?= s(ui_selectable_classes('toggle')) ?> flex">
            <i data-core-icon="smartphone" class="w-3.5 h-3.5"></i> Móvil
          </button>
        </div>
        <span class="label-mono text-[9px] text-secondary">Haz clic en cualquier elemento para editarlo</span>
      </div>
      <!-- iframe preview -->
      <div class="flex-1 overflow-auto flex items-start justify-center p-6">
        <!-- Anchos con estilo inline: el Tailwind compilado del core no incluye clases arbitrarias w-[Npx] -->
        <div :style="viewMode === 'tablet' ? 'width:768px;max-width:100%;' : (viewMode === 'mobile' ? 'width:375px;max-width:100%;' : 'width:100%;max-width:820px;')"
             class="transition-all duration-300 shadow-xl rounded-xl overflow-hidden border border-secondary/15 bg-white"
             @dragover.prevent="$el.style.outline='2px dashed #2563eb'"
             @dragleave="$el.style.outline=''"
             @drop.prevent="$el.style.outline=''; dropBlockOnEmail($event)">
          <iframe id="es-preview-frame"
                  class="w-full border-0 transition-all duration-300"
                  :style="'height:' + iframeHeight + 'px;'"
                  sandbox="allow-same-origin"
                  @load="adjustIframeHeight(); bindPreviewInteractions()">
          </iframe>
        </div>
      </div>
    </div>

    <!-- Right: Actions Panel -->
    <div class="w-72 shrink-0 border-l border-secondary/10 bg-surface flex flex-col overflow-y-auto">
      <div class="p-4 space-y-4">
        <p class="label-mono text-[10px] text-secondary uppercase tracking-widest">Exportar email</p>

        <!-- Copy HTML -->
        <button @click="copyHtml()" data-motion-pop="1"
                class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm', true), ENT_QUOTES) ?> w-full flex items-center gap-3">
          <span class="h-9 w-9 rounded-lg bg-surface flex items-center justify-center text-secondary shrink-0">
            <i data-core-icon="copy" class="w-4 h-4"></i>
          </span>
          <div class="text-left">
            <p class="label-mono text-[10px] text-primary font-bold">Copiar HTML</p>
            <p class="label-mono text-[9px] text-secondary" x-text="showCopySuccess ? '¡Copiado al portapapeles ✓' : 'Código HTML completo'"></p>
          </div>
        </button>

        <!-- Download HTML -->
        <button @click="downloadHtml()" data-motion-pop="1"
                class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm', true), ENT_QUOTES) ?> w-full flex items-center gap-3">
          <span class="h-9 w-9 rounded-lg bg-surface flex items-center justify-center text-secondary shrink-0">
            <i data-core-icon="download" class="w-4 h-4"></i>
          </span>
          <div class="text-left">
            <p class="label-mono text-[10px] text-primary font-bold">Descargar HTML</p>
            <p class="label-mono text-[9px] text-secondary">Archivo .html listo para usar</p>
          </div>
        </button>

        <!-- Print / PDF -->
        <button @click="printEmail()" data-motion-pop="1"
                class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm', true), ENT_QUOTES) ?> w-full flex items-center gap-3">
          <span class="h-9 w-9 rounded-lg bg-surface flex items-center justify-center text-secondary shrink-0">
            <i data-core-icon="file-down" class="w-4 h-4"></i>
          </span>
          <div class="text-left">
            <p class="label-mono text-[10px] text-primary font-bold">Imprimir / Exportar PDF</p>
            <p class="label-mono text-[9px] text-secondary">Vista del email como PDF</p>
          </div>
        </button>

        <hr class="border-secondary/10">

        <!-- Save template -->
        <button id="es-guide-guardar" @click="showSaveModal = true" data-motion-pop="1"
                class="<?= htmlspecialchars(ui_button_classes('primary', 'sm', true), ENT_QUOTES) ?> w-full flex items-center gap-3">
          <span class="h-9 w-9 rounded-lg bg-white/20 flex items-center justify-center shrink-0">
            <i data-core-icon="bookmark" class="w-4 h-4"></i>
          </span>
          <div class="text-left">
            <p class="label-mono text-[10px] font-bold">Guardar plantilla</p>
            <p class="label-mono text-[9px] text-white/70">En mis plantillas guardadas</p>
          </div>
        </button>

        <div x-show="showSaveSuccess" x-transition
             class="bg-emerald-500/10 border border-emerald-500/30 rounded-lg px-3 py-2 label-mono text-[10px] text-emerald-700 flex items-center gap-2">
          <i data-core-icon="check-circle" class="w-3.5 h-3.5"></i>
          Plantilla guardada correctamente
        </div>

        <hr class="border-secondary/10">

        <!-- Regenerate with AI -->
        <div class="space-y-2">
          <p class="label-mono text-[10px] text-secondary uppercase tracking-widest">Regenerar con IA</p>
          <textarea x-model="regenerateInstructions" rows="3"
                    placeholder="Describe qué quieres cambiar... Ej: 'Cambia el tono a más urgente', 'Añade una sección de beneficios', 'Hazlo más corto'"
                    class="w-full bg-neutral px-3 py-2.5 rounded-lg text-xs border border-secondary/20 text-primary placeholder-secondary/40 focus:outline-hidden focus:border-tertiary/40 resize-none"></textarea>
          <button @click="confirmRegenerate()"
                  class="<?= htmlspecialchars(ui_button_classes('secondary', 'md'), ENT_QUOTES) ?> w-full flex items-center justify-center gap-1.5">
            <i data-core-icon="refresh-cw" class="w-3.5 h-3.5"></i>
            Regenerar sección o email
          </button>
        </div>

        <!-- View in templates link -->
        <a href="#" hx-get="router.php?view=email_studio_templates" hx-target="#main-content"
           class="w-full py-2.5 rounded-lg border border-secondary/20 label-mono text-[10px] text-secondary hover:text-tertiary hover:border-tertiary/30 transition-colors flex items-center justify-center gap-2">
          <i data-core-icon="layout-grid" class="w-3.5 h-3.5"></i>
          Ver mis plantillas
        </a>
      </div>
    </div>

  </div><!-- /editor -->

  <!-- ═══════════════════════ MODAL: SAVE TEMPLATE ═══════════════════════ -->
  <div x-show="showSaveModal" x-transition.opacity class="fixed inset-0 bg-black/50 flex items-center justify-center z-50 p-4">
    <div @click.stop x-transition.scale class="bg-surface rounded-2xl shadow-2xl w-full max-w-md p-6 space-y-4">
      <div class="flex items-center justify-between">
        <h3 class="font-display font-bold text-primary text-lg" x-text="(templateId && !saveAsNew) ? 'Actualizar plantilla' : 'Guardar plantilla'"></h3>
        <button @click="showSaveModal = false" class="text-secondary hover:text-primary transition-colors">
          <i data-core-icon="x" class="w-5 h-5"></i>
        </button>
      </div>
      <div class="space-y-3">
        <div>
          <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Nombre de la plantilla <span class="text-red-500">*</span></label>
          <input type="text" x-model="saveName" maxlength="190" placeholder="Ej: Newsletter Mayo 2026 — Primavera"
                 class="w-full bg-neutral px-3 py-2.5 rounded-lg text-sm border border-secondary/20 text-primary focus:outline-hidden focus:border-tertiary/40">
        </div>
        <div>
          <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Categoría</label>
          <select x-model="saveCategory" class="w-full bg-neutral px-3 py-2.5 rounded-lg text-sm border border-secondary/20 text-primary focus:outline-hidden focus:border-tertiary/40">
            <option value="newsletter">Newsletter</option>
            <option value="promocion">Promoción</option>
            <option value="bienvenida">Bienvenida</option>
            <option value="evento">Evento</option>
            <option value="otro">Otro</option>
          </select>
        </div>
        <label x-show="templateId" class="flex items-center gap-2 cursor-pointer">
          <input type="checkbox" x-model="saveAsNew" class="rounded border-secondary/30">
          <span class="label-mono text-[10px] text-secondary">Guardar como plantilla nueva (no sobrescribir la actual)</span>
        </label>
        <p x-show="saveError !== ''" class="label-mono text-[9px] text-red-500" x-text="saveError"></p>
      </div>
      <div class="flex gap-3 pt-2">
        <button @click="showSaveModal = false"
                class="flex-1 py-2.5 rounded-xl border border-secondary/20 label-mono text-[10px] text-secondary hover:border-secondary/40 transition-colors">
          Cancelar
        </button>
        <button @click="saveTemplate()" :disabled="saveName.trim() === '' || saveSaving"
                class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?> flex-1">
          <i data-core-icon="bookmark" class="w-3.5 h-3.5"></i>
          <span x-text="saveSaving ? 'Guardando...' : ((templateId && !saveAsNew) ? 'Actualizar' : 'Guardar')"></span>
        </button>
      </div>
    </div>
  </div>

  <!-- ═══════════════════════ MODAL: CONFIRM REGENERATE ═══════════════════════ -->
  <div x-show="showRegenerateConfirm" x-transition.opacity class="fixed inset-0 bg-black/50 flex items-center justify-center z-50 p-4">
    <div @click.stop x-transition.scale class="bg-surface rounded-2xl shadow-2xl w-full max-w-sm p-6 space-y-4">
      <div class="flex items-center gap-3">
        <span class="h-10 w-10 rounded-xl bg-amber-500/10 text-amber-500 flex items-center justify-center shrink-0">
          <i data-core-icon="refresh-cw" class="w-5 h-5"></i>
        </span>
        <h3 class="font-display font-bold text-primary">¿Regenerar email?</h3>
      </div>
      <p class="text-secondary text-sm">La IA volverá a generar el email aplicando tus instrucciones. Esta acción reemplazará el diseño actual.</p>
      <div class="flex gap-3">
        <button @click="showRegenerateConfirm = false" class="flex-1 py-2.5 rounded-xl border border-secondary/20 label-mono text-[10px] text-secondary hover:border-secondary/40 transition-colors">
          Cancelar
        </button>
        <button @click="regenerateEmail()" class="flex-1 py-2.5 rounded-xl bg-amber-500 text-white label-mono text-[10px] hover:bg-amber-600 transition-colors flex items-center justify-center gap-2">
          <i data-core-icon="refresh-cw" class="w-3.5 h-3.5"></i>
          Regenerar
        </button>
      </div>
    </div>
  </div>

  <!-- ═══════════════════════ MODAL: ICON PICKER ═══════════════════════ -->
  <div x-show="showIconPicker" x-transition.opacity
       class="fixed inset-0 bg-black/50 flex items-center justify-center z-50 p-4"
       @click.self="showIconPicker = false">
    <div class="bg-surface rounded-2xl shadow-2xl w-full max-w-lg p-6 space-y-4 flex flex-col" style="max-height:80vh;">
      <div class="flex items-center justify-between shrink-0">
        <div>
          <h3 class="font-display font-bold text-primary text-lg">Insertar icono</h3>
          <p class="label-mono text-[10px] text-secondary mt-0.5">SVG inline · Compatible con todos los clientes de email</p>
        </div>
        <button @click="showIconPicker = false" class="text-secondary hover:text-primary transition-colors">
          <i data-core-icon="x" class="w-5 h-5"></i>
        </button>
      </div>
      <div class="grid grid-cols-5 gap-2 overflow-y-auto flex-1 pr-1">
        <template x-for="icon in iconLibrary" :key="icon.id">
          <button @click="insertIconBlock(icon.id); showIconPicker = false"
                  class="flex flex-col items-center gap-1.5 p-3 rounded-xl border border-secondary/15 hover:border-tertiary/40 hover:bg-tertiary/5 transition-colors group"
                  :title="icon.label">
            <span class="w-8 h-8 flex items-center justify-center text-secondary group-hover:text-tertiary transition-colors" x-html="icon.svg"></span>
            <span class="label-mono text-[8px] text-secondary group-hover:text-primary text-center leading-tight line-clamp-2" x-text="icon.label"></span>
          </button>
        </template>
      </div>
    </div>
  </div>

</div><!-- /root -->

<style data-fragment-style="email-studio-panel">
/* ── Email Studio: responsive layout ── */

/* Editor 3-col → colapsa en tablet/móvil */
@media (max-width: 1023px) {
  #es-root [x-show="step === 'editor'"] {
    flex-direction: column !important;
    overflow-y: auto !important;
  }
  #es-root [x-show="step === 'editor'"] > div:first-child,
  #es-root [x-show="step === 'editor'"] > div:last-child {
    width: 100% !important;
    border-right: none !important;
    border-left: none !important;
    border-bottom: 1px solid var(--color-secondary, #94a3b8) !important;
    border-bottom-opacity: 0.15 !important;
    max-height: 40vh;
    overflow-y: auto;
  }
}

/* Paleta de colores: compacta en móvil */
@media (max-width: 767px) {
  #es-root [data-auto-animate="1"] > div {
    flex-wrap: wrap;
  }
  #es-root [data-auto-animate="1"] input[type="color"] {
    height: 24px !important;
    width: 28px !important;
  }
  /* Grid de imágenes 2 columnas en móvil */
  #es-root .flex.flex-wrap.gap-3 {
    display: grid !important;
    grid-template-columns: repeat(2, 1fr);
    gap: 8px;
  }
  /* Botones de acción ancho completo */
  #es-root [x-show="step === 'editor'"] > div:last-child .w-full {
    width: 100%;
  }
}

/* CTA field grid en tablet */
@media (min-width: 768px) and (max-width: 1023px) {
  #es-root .grid.grid-cols-2.gap-4 {
    grid-template-columns: 1fr 1fr;
  }
}

/* ── Header del email generado (vista previa desktop) ── */
.es-email-header-table { width: 100%; border-collapse: collapse; }
.es-email-header-table td { vertical-align: middle; }
</style>

<script data-fragment-script="email-studio-panel">
if (!window.nxConfirm) {
  // Confirmación accesible con promesa (sustituye a window.confirm): role=alertdialog, foco atrapado, Escape cancela, devuelve el foco.
  window.nxConfirm = function (msg, opts) {
    opts = opts || {};
    return new Promise(function (resolve) {
      var prev = document.activeElement;
      var ov = document.createElement('div');
      ov.setAttribute('data-nx-confirm', '1');
      ov.className = 'fixed inset-0 z-[400] flex items-center justify-center bg-slate-900/50 p-4';
      ov.innerHTML = '<div role="alertdialog" aria-modal="true" aria-labelledby="nx-confirm-msg" class="w-full max-w-sm rounded-xl bg-white p-5 shadow-xl">'
        + '<p id="nx-confirm-msg" class="text-sm text-slate-800 whitespace-pre-line"></p>'
        + '<div class="mt-4 flex justify-end gap-2">'
        + '<button type="button" data-nx-cancel class="inline-flex items-center rounded-lg border border-slate-300 px-3 py-1.5 text-[12.5px] font-medium text-slate-700 hover:bg-slate-50"></button>'
        + '<button type="button" data-nx-ok class="inline-flex items-center rounded-lg px-3 py-1.5 text-[12.5px] font-semibold text-white ' + (opts.tone === 'danger' ? 'bg-red-600 hover:bg-red-500' : 'bg-slate-900 hover:bg-slate-700') + '"></button>'
        + '</div></div>';
      ov.querySelector('#nx-confirm-msg').textContent = String(msg);
      ov.querySelector('[data-nx-cancel]').textContent = opts.cancelLabel || 'Cancelar';
      ov.querySelector('[data-nx-ok]').textContent = opts.okLabel || 'Aceptar';
      var onKey = function (e) {
        if (e.key === 'Escape') { e.preventDefault(); done(false); return; }
        if (e.key === 'Tab') {
          var b = ov.querySelectorAll('button'); var f = b[0], l = b[b.length - 1];
          if (e.shiftKey && document.activeElement === f) { e.preventDefault(); l.focus(); }
          else if (!e.shiftKey && document.activeElement === l) { e.preventDefault(); f.focus(); }
        }
      };
      var done = function (ok) {
        ov.remove(); document.removeEventListener('keydown', onKey, true);
        if (prev && prev.focus) { try { prev.focus(); } catch (e) {} }
        resolve(ok);
      };
      ov.querySelector('[data-nx-cancel]').addEventListener('click', function () { done(false); });
      ov.querySelector('[data-nx-ok]').addEventListener('click', function () { done(true); });
      ov.addEventListener('click', function (e) { if (e.target === ov) done(false); });
      document.addEventListener('keydown', onKey, true);
      document.body.appendChild(ov);
      ov.querySelector('[data-nx-ok]').focus();
    });
  };
}

(() => {
  // Referencias al DOM del iframe de preview (no reactivas: Alpine no debe proxificar nodos)
  let _selEl = null, _selRow = null, _suppressRender = false, _syncTimer = null;

  const factory = () => ({
    // Navigation state
    step: 'select',   // select | form | generating | compare | editor
    mode: 'brand',    // brand | url | image

    // Neuromarketing comparison
    neuro: {
      originalText: '', transformedText: '', useTransformed: true,
      originalSubject: '', improvedSubject: '', useImprovedSubject: true,
      originalCta: '', improvedCta: '', useImprovedCta: true,
    },

    // Brand mode
    brand: {
      name: '', logoPreview: '', logoBase64: '',
      colors: [{hex: '#2563eb', name: 'Principal'}, {hex: '#0f172a', name: 'Secundario'}],
      subject: '', message: '', tone: 'professional',
      ctaText: '', ctaUrl: '', websiteUrl: '',
      images: [],
      signature: '', showSigPreview: false,
    },

    // URL mode
    url: { siteUrl: '', instructions: '', signature: '' },

    // Formato y estructura — compartido por los 3 modos
    design: { format: 'standard_600', layout: 'hero_text_cta' },

    // Formatos personalizados del usuario (tabla es_custom_formats)
    customFormats: <?php echo $customFormatsJson; ?> || [],
    fmtNew: { open: false, name: '', width: 600, saving: false, error: '' },

    // Image mode
    img: {
      refPreview: '', refBase64: '', logoPreview: '', logoBase64: '',
      colors: [], images: [], instructions: '', text: '', signature: '',
    },

    // Email format options — width en px, kind controla el dibujo del mockup
    emailFormats: [
      {key: 'standard_600', width: 600, kind: 'std',    label: 'Estándar',         desc: 'El clásico: se ve bien en cualquier bandeja.', recommended: true},
      {key: 'compact_480',  width: 480, kind: 'std',    label: 'Compacto móvil',   desc: 'Estrecho, pensado para leer en el teléfono.'},
      {key: 'slim_520',     width: 520, kind: 'std',    label: 'Esbelto',          desc: 'Fino y elegante: invitaciones y avisos breves.'},
      {key: 'wide_720',     width: 720, kind: 'std',    label: 'Amplio',           desc: 'Más aire para fotos y columnas.'},
      {key: 'full_800',     width: 800, kind: 'std',    label: 'Panorámico',       desc: 'Ocupa casi todo el ancho del ordenador.'},
      {key: 'newsletter',   width: 600, kind: 'tall',   label: 'Newsletter largo', desc: 'Como una revista: varias secciones seguidas.'},
      {key: 'one_pager',    width: 600, kind: 'visual', label: 'Póster visual',    desc: 'Una gran imagen y muy poco texto.'},
    ],

    // Layout options — layoutMock(key) dibuja el esquema de cada una
    emailLayouts: [
      {key: 'hero_text_cta',  label: 'Clásico',                    desc: 'Portada + texto + botón'},
      {key: 'impact_header',  label: 'Impacto + beneficios',       desc: 'Ideal para promociones'},
      {key: 'card_grid',      label: 'Tarjetas en cuadrícula',     desc: 'Varios productos o ideas'},
      {key: 'image_text_alt', label: 'Imagen y texto alternados',  desc: 'Para contar una historia'},
      {key: 'minimal_clean',  label: 'Minimalista moderno',        desc: 'Limpio, con mucho blanco'},
      {key: 'dark_elegant',   label: 'Oscuro premium',             desc: 'Elegante y exclusivo'},
    ],

    // Block library for editor
    blockLibrary: [
      {id: 'text',       icon: 'align-left',      label: 'Bloque de texto',          desc: 'Párrafo de contenido'},
      {id: 'image',      icon: 'image',            label: 'Bloque de imagen',         desc: 'Imagen centrada'},
      {id: 'cta',        icon: 'mouse-pointer',    label: 'Botón / CTA',              desc: 'Llamada a la acción'},
      {id: 'divider',    icon: 'minus',            label: 'Separador',                desc: 'Línea divisoria'},
      {id: 'columns',    icon: 'columns',          label: 'Tres columnas',            desc: 'Grid de 3 bloques'},
      {id: 'testimonial',icon: 'quote',            label: 'Testimonio',               desc: 'Cita con autor'},
      {id: 'social',     icon: 'share-2',          label: 'Iconos sociales',          desc: 'RRSS del pie'},
      {id: 'footer',     icon: 'align-justify',    label: 'Pie de página',            desc: 'Footer corporativo'},
    ],

    // Librería de iconos SVG inline para el selector
    iconLibrary: [
      {id:'email',        label:'Email',       svg:'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="32" height="32"><rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"/></svg>'},
      {id:'phone',        label:'Teléfono',    svg:'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="32" height="32"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07A19.5 19.5 0 0 1 4.15 12 19.79 19.79 0 0 1 1.08 3.5 2 2 0 0 1 3.06 1.32h3a2 2 0 0 1 2 1.72c.127.96.361 1.903.7 2.81a2 2 0 0 1-.45 2.11L7.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.907.339 1.85.573 2.81.7A2 2 0 0 1 21 16.92z"/></svg>'},
      {id:'web',          label:'Web',         svg:'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="32" height="32"><circle cx="12" cy="12" r="10"/><line x1="2" y1="12" x2="22" y2="12"/><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/></svg>'},
      {id:'check',        label:'Check',       svg:'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="32" height="32"><polyline points="20 6 9 17 4 12"/></svg>'},
      {id:'star',         label:'Estrella',    svg:'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="32" height="32"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg>'},
      {id:'arrow-right',  label:'Flecha',      svg:'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="32" height="32"><line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/></svg>'},
      {id:'home',         label:'Casa',        svg:'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="32" height="32"><path d="m3 9 9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>'},
      {id:'calendar',     label:'Calendario',  svg:'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="32" height="32"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>'},
      {id:'clock',        label:'Reloj',       svg:'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="32" height="32"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>'},
      {id:'user',         label:'Persona',     svg:'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="32" height="32"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>'},
      {id:'building',     label:'Empresa',     svg:'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="32" height="32"><rect x="2" y="7" width="20" height="14" rx="2" ry="2"/><path d="M16 21V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16"/></svg>'},
      {id:'gift',         label:'Regalo',      svg:'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="32" height="32"><polyline points="20 12 20 22 4 22 4 12"/><rect x="2" y="7" width="20" height="5"/><line x1="12" y1="22" x2="12" y2="7"/><path d="M12 7H7.5a2.5 2.5 0 0 1 0-5C11 2 12 7 12 7z"/><path d="M12 7h4.5a2.5 2.5 0 0 0 0-5C13 2 12 7 12 7z"/></svg>'},
      {id:'cart',         label:'Carrito',     svg:'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="32" height="32"><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/></svg>'},
      {id:'heart',        label:'Corazón',     svg:'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="32" height="32"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/></svg>'},
      {id:'map-pin',      label:'Ubicación',   svg:'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="32" height="32"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>'},
      {id:'shield',       label:'Seguridad',   svg:'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="32" height="32"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>'},
      {id:'zap',          label:'Rápido',      svg:'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="32" height="32"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/></svg>'},
      {id:'trending-up',  label:'Crecimiento', svg:'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="32" height="32"><polyline points="23 6 13.5 15.5 8.5 10.5 1 18"/><polyline points="17 6 23 6 23 12"/></svg>'},
      {id:'award',        label:'Premio',      svg:'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="32" height="32"><circle cx="12" cy="8" r="6"/><path d="M15.477 12.89 17 22l-5-3-5 3 1.523-9.11"/></svg>'},
      {id:'lock',         label:'Privado',     svg:'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="32" height="32"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>'},
      {id:'truck',        label:'Envío',       svg:'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="32" height="32"><rect x="1" y="3" width="15" height="13"/><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"/><circle cx="5.5" cy="18.5" r="2.5"/><circle cx="18.5" cy="18.5" r="2.5"/></svg>'},
      {id:'message',      label:'Chat',        svg:'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="32" height="32"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>'},
      {id:'instagram',    label:'Instagram',   svg:'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="32" height="32"><rect x="2" y="2" width="20" height="20" rx="5" ry="5"/><path d="M16 11.37A4 4 0 1 1 12.63 8 4 4 0 0 1 16 11.37z"/><line x1="17.5" y1="6.5" x2="17.51" y2="6.5"/></svg>'},
      {id:'linkedin',     label:'LinkedIn',    svg:'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="32" height="32"><path d="M16 8a6 6 0 0 1 6 6v7h-4v-7a2 2 0 0 0-2-2 2 2 0 0 0-2 2v7h-4v-7a6 6 0 0 1 6-6z"/><rect x="2" y="9" width="4" height="12"/><circle cx="4" cy="4" r="2"/></svg>'},
      {id:'facebook',     label:'Facebook',    svg:'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="32" height="32"><path d="M18 2h-3a5 5 0 0 0-5 5v3H7v4h3v8h4v-8h3l1-4h-4V7a1 1 0 0 1 1-1h3z"/></svg>'},
      {id:'twitter',      label:'Twitter/X',   svg:'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="32" height="32"><path d="M22 4s-.7 2.1-2 3.4c1.6 10-9.4 17.3-18 11.6 2.2.1 4.4-.6 6-2C3 15.5.5 9.6 3 5c2.2 2.6 5.6 4.1 9 4-.9-4.2 4-6.6 7-3.8 1.1 0 3-1.2 3-1.2z"/></svg>'},
      {id:'youtube',      label:'YouTube',     svg:'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="32" height="32"><path d="M22.54 6.42a2.78 2.78 0 0 0-1.95-1.96C18.88 4 12 4 12 4s-6.88 0-8.59.46a2.78 2.78 0 0 0-1.95 1.96A29 29 0 0 0 1 11.75a29 29 0 0 0 .46 5.33A2.78 2.78 0 0 0 3.41 19.1C5.12 19.56 12 19.56 12 19.56s6.88 0 8.59-.46a2.78 2.78 0 0 0 1.95-1.95 29 29 0 0 0 .46-5.25 29 29 0 0 0-.46-5.33z"/><polygon points="9.75 15.02 15.5 11.75 9.75 8.48 9.75 15.02"/></svg>'},
      {id:'percent',      label:'Descuento',   svg:'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="32" height="32"><line x1="19" y1="5" x2="5" y2="19"/><circle cx="6.5" cy="6.5" r="2.5"/><circle cx="17.5" cy="17.5" r="2.5"/></svg>'},
      {id:'bell',         label:'Notif.',      svg:'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="32" height="32"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>'},
      {id:'info',         label:'Info',        svg:'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="32" height="32"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>'},
      {id:'diamond',      label:'Premium',     svg:'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="32" height="32"><path d="M2.7 10.3a2.41 2.41 0 0 0 0 3.41l7.59 7.59a2.41 2.41 0 0 0 3.41 0l7.59-7.59a2.41 2.41 0 0 0 0-3.41L13.7 2.71a2.41 2.41 0 0 0-3.41 0z"/></svg>'},
      {id:'leaf',         label:'Eco',         svg:'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="32" height="32"><path d="M11 20A7 7 0 0 1 9.8 6.1C15.5 5 17 4.48 19 2c1 2 2 4.18 2 8 0 5.5-4.78 10-10 10z"/><path d="M2 21c0-3 1.85-5.36 5.08-6C9.5 14.52 12 13 13 12"/></svg>'},
      {id:'sun',          label:'Destacado',   svg:'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="32" height="32"><circle cx="12" cy="12" r="5"/><line x1="12" y1="1" x2="12" y2="3"/><line x1="12" y1="21" x2="12" y2="23"/><line x1="4.22" y1="4.22" x2="5.64" y2="5.64"/><line x1="18.36" y1="18.36" x2="19.78" y2="19.78"/><line x1="1" y1="12" x2="3" y2="12"/><line x1="21" y1="12" x2="23" y2="12"/><line x1="4.22" y1="19.78" x2="5.64" y2="18.36"/><line x1="18.36" y1="5.64" x2="19.78" y2="4.22"/></svg>'},
    ],

    // Generation
    genSteps: [], genStep: 0,

    // Editor state
    templateId: null,
    templateHtml: '',
    editorTab: 'design',
    viewMode: 'desktop',
    editorColors: [{hex: '#2563eb', name: 'Principal'}, {hex: '#0f172a', name: 'Secundario'}],
    editorFont: 'Arial, Helvetica, sans-serif',
    iframeHeight: 600,

    // Selección de elemento en la vista previa
    sel: {
      active: false, type: '', text: '', href: '', imgSrc: '', alt: '',
      color: '#374151', bgColor: '#2563eb', fontSize: 16, align: 'left', bold: false,
      radius: 8, widthPct: 100, bgSection: '#ffffff', aiInstruction: '', aiLoading: false, aiError: '',
      // Nuevos campos
      fontFamily: 'Arial, Helvetica, sans-serif', lineHeight: 1.7,
      imgHref: '',
      bgSectionType: 'color', bgSectionImage: '', bgSectionPos: 'center center',
      bgSectionSize: 'cover', bgSectionRepeat: false,
      paddingV: 24, paddingH: 40,
    },

    // Modal selector de iconos
    showIconPicker: false,

    // Adaptar estilo desde logo o firma
    extract: { sigHtml: '', colors: [], font: '', logoPreview: '', applied: false },

    // Rewrite
    rewriteOriginal: '', rewriteInstruction: '', rewriteResult: '', rewriteLoading: false, rewriteError: '',

    // Save modal
    showSaveModal: false, saveName: '', saveCategory: 'otro', saveError: '', saveSaving: false, saveAsNew: false,
    showSaveSuccess: false, showCopySuccess: false,

    // Regenerate modal
    showRegenerateConfirm: false, regenerateInstructions: '',

    // Error inline (reemplaza alert)
    genError: '',

    // ── INIT
    init() {
      // Load existing template if PHP injected one
      const editData = <?php echo $editTemplateJson; ?>;
      if (editData && editData.id) {
        this.templateId  = editData.id;
        this.templateHtml = editData.html_content || '';
        // Precarga nombre/categoría reales para que "Guardar plantilla" pueda
        // actualizar esta misma plantilla en vez de crear siempre una copia.
        this.saveName     = editData.name || '';
        this.saveCategory = ['newsletter','promocion','bienvenida','evento','otro'].includes(editData.category) ? editData.category : 'otro';
        try {
          const _parsed = JSON.parse(editData.colors_json || '[]');
          if (Array.isArray(_parsed) && _parsed.length > 0) {
              const _valid = _parsed.filter(c => c && typeof c === 'object' && c.hex);
              if (_valid.length > 0) this.editorColors = _valid;
          }
      } catch(_) {}
        this.step = 'editor';
        this.$nextTick(() => this.updatePreview());
      }

      this.$watch('templateHtml', () => {
        // Las ediciones hechas directamente sobre el iframe ya están en pantalla:
        // re-renderizar destruiría la selección y el cursor del usuario.
        if (_suppressRender) { _suppressRender = false; return; }
        this.$nextTick(() => this.updatePreview());
      });

      if (window.CoreIcons) window.CoreIcons.mount(document.getElementById('es-root'));
    },

    // ── NAVIGATION
    selectMode(m) { this.mode = m; this.step = 'form'; this.genError = ''; },

    switchMode(m) {
      if (this.step === 'editor') return;
      this.mode = m;
      this.genError = '';
      if (this.step !== 'form') this.step = 'form';
    },

    resetToSelect() {
      nxConfirm('¿Crear un nuevo email? Perderás el progreso actual si no has guardado.').then((ok) => {
        if (!ok) return;
        this.step = 'select';
        this.templateHtml = '';
        this.templateId = null;
        this.genError = '';
        this.saveName = '';
        this.saveCategory = 'otro';
        this.saveAsNew = false;
      });
    },

    // ── VALIDATION — lee del DOM para evitar desfases de Alpine x-if
    _domVal(id, fallback = '') {
      const el = document.getElementById(id);
      return (el && el.value.trim()) ? el.value.trim() : (fallback || '').trim();
    },

    canGenerate() {
      if (this.mode === 'brand') {
        const name = this._domVal('es-brand-name', this.brand.name);
        const msg  = this._domVal('es-brand-message', this.brand.message);
        return name !== '' && msg !== '';
      }
      if (this.mode === 'url') {
        const site = this._domVal('es-url-site', this.url.siteUrl);
        const ins  = this._domVal('es-url-instructions', this.url.instructions);
        return site !== '' && ins !== '';
      }
      if (this.mode === 'image') return this.img.refBase64 !== '';
      return false;
    },

    genButtonLabel() {
      if (this.mode === 'brand') return 'Analizar y Generar Email →';
      if (this.mode === 'url')   return 'Analizar web y Generar →';
      return 'Analizar referencia y Generar →';
    },

    // ── FILE HANDLERS
    handleLogoUpload(event, target) {
      const file = event.target.files[0];
      if (!file) return;
      const reader = new FileReader();
      reader.onload = (e) => {
        const result = e.target.result;
        if (target === 'brand') { this.brand.logoPreview = result; this.brand.logoBase64 = result; }
        else { this.img.logoPreview = result; this.img.logoBase64 = result; }
      };
      reader.readAsDataURL(file);
    },

    handleRefImageUpload(event) {
      const file = event.target.files[0];
      if (!file) return;
      const reader = new FileReader();
      reader.onload = (e) => { this.img.refPreview = e.target.result; this.img.refBase64 = e.target.result; };
      reader.readAsDataURL(file);
    },

    handleImagesUpload(event, target) {
      Array.from(event.target.files).forEach(file => {
        const reader = new FileReader();
        reader.onload = (e) => {
          const obj = {name: file.name, preview: e.target.result, base64: e.target.result, enhance: true};
          if (target === 'brand') this.brand.images.push(obj);
          else this.img.images.push(obj);
        };
        reader.readAsDataURL(file);
      });
    },

    validateHex(event, color) {
      let val = event.target.value.trim();
      if (!val.startsWith('#')) val = '#' + val;
      if (/^#[0-9a-fA-F]{6}$/.test(val)) color.hex = val;
    },

    // ── FORMATOS: catálogo, mockups a escala y personalizados
    allFormats() {
      const custom = (this.customFormats || []).map(f => ({
        key: 'custom_' + f.id, id: f.id, width: parseInt(f.width_px, 10) || 600,
        kind: 'std', label: f.name, desc: 'Formato personalizado', custom: true,
      }));
      return [...this.emailFormats, ...custom];
    },

    currentFormat() {
      return this.allFormats().find(f => f.key === this.design.format) || this.emailFormats[0];
    },

    formatSummary() {
      const f  = this.currentFormat();
      const ly = this.emailLayouts.find(l => l.key === this.design.layout);
      return f.label + ' · ' + (ly ? ly.label : '');
    },

    widthHint(w) {
      if (w <= 460)  return 'como la pantalla de un móvil';
      if (w <= 560)  return 'estrecho y elegante';
      if (w <= 640)  return 'el tamaño habitual de un email';
      if (w <= 740)  return 'ancho, con más aire';
      return 'casi toda la pantalla del ordenador';
    },

    // Dibuja a escala el email dentro de una "pantalla" (900px de referencia).
    // Todo con estilos inline: el Tailwind compilado de producción no trae estas utilidades.
    fmtMock(fmt, h = 88) {
      const pct  = Math.max(30, Math.min(96, Math.round((fmt.width / 900) * 100)));
      const line = (w, c = '#cbd5e1') => `<div style="height:3px;width:${w}%;background:${c};border-radius:2px;"></div>`;
      const pill = (align = 'center') => `<div style="height:7px;width:42%;background:#6366f1;border-radius:99px;margin:${align === 'center' ? '2px auto 0' : '2px 0 0'};"></div>`;
      let inner;
      if (fmt.kind === 'visual') {
        inner = `<div style="flex:1;background:linear-gradient(135deg,#6366f1,#0f172a);border-radius:3px;"></div>${line(70)}${pill()}`;
      } else if (fmt.kind === 'tall') {
        inner = `<div style="height:9px;background:linear-gradient(135deg,#6366f1,#0f172a);border-radius:2px;"></div>`
              + `${line(90)}${line(75)}`
              + `<div style="height:8px;background:#e2e8f0;border-radius:2px;"></div>`
              + `${line(85)}${line(60)}`
              + `<div style="height:8px;background:#e2e8f0;border-radius:2px;"></div>`
              + `<div style="height:6px;background:linear-gradient(#f8fafc,transparent);border-radius:2px;margin-top:-2px;"></div>`;
      } else {
        inner = `<div style="height:6px;background:#0f172a;border-radius:2px;"></div>`
              + `<div style="height:22px;background:linear-gradient(135deg,#6366f1,#0f172a);border-radius:3px;"></div>`
              + `${line(92)}${line(78)}${line(55)}${pill()}`;
      }
      return `<div style="height:${h}px;background:#e2e8f0;border-radius:8px;padding:7px 4px;display:flex;justify-content:center;overflow:hidden;">`
           +   `<div style="width:${pct}%;background:#ffffff;border-radius:4px;box-shadow:0 1px 5px rgba(15,23,42,.25);padding:5px;display:flex;flex-direction:column;gap:3px;overflow:hidden;">${inner}</div>`
           + `</div>`;
    },

    // Esquema en miniatura de cada estructura de contenido
    layoutMock(key) {
      const line = (w, c = '#cbd5e1') => `<div style="height:3px;width:${w}%;background:${c};border-radius:2px;"></div>`;
      const pill = (bg = '#6366f1', center = true) => `<div style="height:7px;width:44%;background:${bg};border-radius:99px;${center ? 'margin:2px auto 0;' : 'margin-top:2px;'}"></div>`;
      const hero = (h) => `<div style="height:${h}px;background:linear-gradient(135deg,#6366f1,#0f172a);border-radius:3px;"></div>`;
      const card = `<div style="flex:1;height:16px;background:#e0e7ff;border-radius:3px;"></div>`;
      const img  = `<div style="width:38%;height:14px;background:#c7d2fe;border-radius:3px;"></div>`;
      const txt  = `<div style="flex:1;display:flex;flex-direction:column;gap:3px;justify-content:center;">${line(100)}${line(70)}</div>`;
      let inner;
      switch (key) {
        case 'impact_header':
          inner = hero(20) + `<div style="display:flex;gap:3px;">${card}${card}${card}</div>` + line(80) + pill();
          break;
        case 'card_grid':
          inner = hero(14)
                + `<div style="display:flex;gap:3px;">${card}${card}</div>`
                + `<div style="display:flex;gap:3px;">${card}${card}</div>`
                + pill();
          break;
        case 'image_text_alt':
          inner = hero(12)
                + `<div style="display:flex;gap:4px;align-items:stretch;">${img}${txt}</div>`
                + `<div style="display:flex;gap:4px;align-items:stretch;">${txt}${img}</div>`
                + pill();
          break;
        case 'minimal_clean':
          inner = `<div style="height:4px;width:20%;background:#94a3b8;border-radius:2px;"></div>`
                + `<div style="height:3px;width:14%;background:#6366f1;border-radius:2px;margin-top:4px;"></div>`
                + `<div style="height:6px;width:70%;background:#0f172a;border-radius:2px;"></div>`
                + line(88) + line(62) + pill('#6366f1', false);
          break;
        case 'dark_elegant':
          return `<div style="height:74px;background:#0f172a;border-radius:8px;padding:9px 12px;display:flex;flex-direction:column;gap:4px;align-items:center;justify-content:center;">`
               +   `<div style="height:3px;width:30%;background:#6366f1;border-radius:2px;"></div>`
               +   `<div style="height:6px;width:72%;background:rgba(255,255,255,.85);border-radius:2px;"></div>`
               +   `<div style="height:3px;width:55%;background:rgba(255,255,255,.35);border-radius:2px;"></div>`
               +   `<div style="height:3px;width:44%;background:rgba(255,255,255,.35);border-radius:2px;"></div>`
               +   `<div style="height:8px;width:40%;background:#6366f1;border-radius:99px;margin-top:2px;"></div>`
               + `</div>`;
        default: // hero_text_cta
          inner = `<div style="height:5px;background:#0f172a;border-radius:2px;"></div>`
                + hero(20) + line(92) + line(75) + line(50) + pill();
      }
      return `<div style="height:74px;background:#ffffff;border:1px solid #e2e8f0;border-radius:8px;padding:8px 12px;display:flex;flex-direction:column;gap:4px;overflow:hidden;">${inner}</div>`;
    },

    async saveCustomFormat() {
      this.fmtNew.error = '';
      const name = this.fmtNew.name.trim();
      if (name === '') { this.fmtNew.error = 'Ponle un nombre al formato.'; return; }
      this.fmtNew.saving = true;
      try {
        const fd = new FormData();
        fd.append('name', name);
        fd.append('width_px', this.fmtNew.width);
        const resp = await fetch('router.php?view=email_studio_panel&action=save_custom_format&ajax=1', {method: 'POST', body: fd, headers: {Accept: 'application/json'}});
        const data = await resp.json();
        if (data.ok) {
          this.customFormats.unshift({id: data.id, name: data.name, width_px: data.width_px, height_px: data.height_px});
          this.design.format = 'custom_' + data.id;
          this.fmtNew = { open: false, name: '', width: 600, saving: false, error: '' };
        } else {
          this.fmtNew.error = data.error || 'No se pudo guardar el formato.';
        }
      } catch (e) {
        this.fmtNew.error = 'Error de conexión al guardar el formato.';
      }
      this.fmtNew.saving = false;
    },

    async deleteCustomFormat(fmt) {
      if (!fmt.custom || !(await nxConfirm(`¿Eliminar el formato "${fmt.label}"?`, { tone: 'danger' }))) return;
      try {
        const fd = new FormData();
        fd.append('id', fmt.id);
        const resp = await fetch('router.php?view=email_studio_panel&action=delete_custom_format&ajax=1', {method: 'POST', body: fd, headers: {Accept: 'application/json'}});
        const data = await resp.json();
        if (data.ok) {
          this.customFormats = this.customFormats.filter(f => f.id !== fmt.id);
          if (this.design.format === fmt.key) this.design.format = 'standard_600';
        }
      } catch (e) {}
    },

    // ── GENERATION
    buildFormData() {
      const fd = new FormData();
      // Lee del DOM como fuente primaria; Alpine state como fallback
      const v = (id, alpineVal) => this._domVal(id, alpineVal);

      fd.append('mode', this.mode);

      // En modo URL no se eligen colores: enviar [] permite al backend
      // derivar la paleta de la firma HTML si el usuario adjuntó una.
      const colorsData = this.mode === 'brand' ? this.brand.colors
                       : this.mode === 'image'  ? this.img.colors
                       : [];
      fd.append('colors', JSON.stringify(colorsData));

      // Formato y estructura compartidos por los 3 modos
      const curFmt = this.currentFormat();
      fd.append('format', this.design.format);
      fd.append('layout', this.design.layout);
      if (curFmt.custom) fd.append('format_width', curFmt.width);

      if (this.mode === 'brand') {
        fd.append('brand_name',  v('es-brand-name',    this.brand.name));
        fd.append('subject',     v('es-brand-subject', this.brand.subject));
        fd.append('message',     v('es-brand-message', this.brand.message));
        fd.append('tone',        this.brand.tone    || 'professional');
        fd.append('cta_text',    this.brand.ctaText || '');
        fd.append('cta_url',     this.brand.ctaUrl  || '#');
        fd.append('website_url', this.brand.websiteUrl || '');
        fd.append('logo_base64', this.brand.logoBase64 || '');
        fd.append('signature',   this.brand.signature || '');
        fd.append('images',      JSON.stringify(this.brand.images.map(i => ({base64: i.base64, enhance: i.enhance}))));
      } else if (this.mode === 'url') {
        fd.append('site_url',     v('es-url-site',         this.url.siteUrl));
        fd.append('instructions', v('es-url-instructions', this.url.instructions));
        fd.append('signature',   this.url.signature || '');
      } else {
        fd.append('ref_base64',   this.img.refBase64   || '');
        fd.append('logo_base64',  this.img.logoBase64  || '');
        fd.append('instructions', this.img.instructions || '');
        fd.append('text',         this.img.text        || '');
        fd.append('signature',    this.img.signature   || '');
        fd.append('images',       JSON.stringify(this.img.images.map(i => ({base64: i.base64, enhance: i.enhance}))));
      }
      return fd;
    },

    getGenSteps() {
      const hasImages = (this.mode === 'brand' && this.brand.images.length > 0) ||
                        (this.mode === 'image' && this.img.images.length > 0);
      const steps = [{label: 'Analizando tu información...', icon: 'search'}];
      if (this.mode === 'url')   steps.push({label: 'Analizando tu sitio web...', icon: 'globe'});
      if (this.mode === 'image') steps.push({label: 'Analizando estructura visual de referencia...', icon: 'scan-eye'});
      steps.push({label: 'Aplicando neuromarketing y copywriting persuasivo...', icon: 'brain'});
      if (hasImages) steps.push({label: 'Mejorando imágenes con tu paleta de marca...', icon: 'wand-2'});
      steps.push({label: 'Construyendo el diseño HTML...', icon: 'code-2'});
      steps.push({label: '¡Tu email está listo!', icon: 'check-circle'});
      return steps;
    },

    async generate() {
      this.genError = '';
      this.step = 'generating';
      const steps = this.getGenSteps();
      this.genSteps = steps.map(s => ({...s, done: false, active: false}));

      let fetchData = null;

      for (let i = 0; i < this.genSteps.length; i++) {
        this.genSteps[i].active = true;
        if (i > 0) this.genSteps[i-1].done = true;

        // Do the actual fetch on the penultimate step
        if (i === this.genSteps.length - 2) {
          const fd = this.buildFormData();
          let resp = null;
          let rawBody = '';
          try {
            resp = await fetch('router.php?view=email_studio_panel&action=generate&ajax=1', {method: 'POST', body: fd, headers: {Accept: 'application/json'}});
            rawBody = await resp.text();
            try {
              fetchData = JSON.parse(rawBody);
            } catch(parseErr) {
              const trimmed = rawBody.trim();
              let msg;
              if (!resp.ok) {
                msg = `Error del servidor (${resp.status}). ${trimmed.startsWith('<') ? 'Respuesta no válida del backend.' : trimmed.slice(0, 200)}`;
              } else if (trimmed.startsWith('<')) {
                msg = 'Error de sesión. Recarga la página e inténtalo de nuevo.';
              } else {
                // Diagnóstico: bytes totales, inicio, final y mensaje JS del SyntaxError.
                const bytes = trimmed.length;
                const head = trimmed.slice(0, 150);
                const tail = trimmed.slice(-150);
                const pjs = parseErr && parseErr.message ? parseErr.message : 'JSON.parse falló';
                msg = `Respuesta inválida del servidor (${bytes} bytes). ${pjs} · INICIO: ${head} … FINAL: ${tail}`;
                console.warn('[email_studio] raw response:', trimmed);
              }
              this.genError = msg;
              this.step = 'form';
              return;
            }
            if (!fetchData.ok) {
              this.genError = fetchData.error || 'Error al generar el email. Revisa los campos obligatorios e inténtalo de nuevo.';
              this.step = 'form';
              this.$nextTick(() => { document.getElementById('es-brand-name')?.focus(); });
              return;
            }
          } catch(e) {
            this.genError = 'Error de conexión: ' + (e && e.message ? e.message : 'no se pudo contactar con el servidor.');
            this.step = 'form';
            return;
          }
        }

        await new Promise(r => setTimeout(r, i < this.genSteps.length - 2 ? 750 : 200));
      }

      this.genSteps[this.genSteps.length - 1].done = true;
      await new Promise(r => setTimeout(r, 400));

      if (fetchData) {
        this.templateId      = fetchData.id;
        this.templateHtml    = fetchData.html;
        if (Array.isArray(fetchData.colors) && fetchData.colors.length > 0) {
          const _fc = fetchData.colors.filter(c => c && typeof c === 'object' && c.hex);
          if (_fc.length > 0) this.editorColors = _fc;
        }
        this.neuro.originalText    = fetchData.original_text    || '';
        this.neuro.transformedText = fetchData.transformed_text || '';
        this.neuro.originalSubject = fetchData.original_subject || '';
        this.neuro.improvedSubject = fetchData.improved_subject || '';
        this.neuro.originalCta     = fetchData.original_cta     || '';
        this.neuro.improvedCta     = fetchData.improved_cta     || '';

        if (this.neuro.originalText && this.neuro.transformedText && this.neuro.originalText !== this.neuro.transformedText) {
          this.step = 'compare';
        } else {
          this.step = 'editor';
          this.$nextTick(() => this.updatePreview());
        }
      }

      if (window.CoreIcons) window.CoreIcons.mount(document.getElementById('es-root'));
    },

    // ── EDITOR
    updatePreview() {
      const iframe = document.getElementById('es-preview-frame');
      if (!iframe || !this.templateHtml) return;
      // El re-render crea un documento nuevo: cualquier selección anterior queda huérfana.
      _selEl = null; _selRow = null;
      this.sel.active = false;
      iframe.srcdoc = this.templateHtml;
    },

    // ── SELECCIÓN EN LA VISTA PREVIA
    previewDoc() {
      const iframe = document.getElementById('es-preview-frame');
      try { return iframe ? iframe.contentWindow.document : null; } catch (e) { return null; }
    },

    bindPreviewInteractions() {
      const doc = this.previewDoc();
      if (!doc || !doc.body || doc.__esBound) return;
      doc.__esBound = true;

      this.initRowDrag(doc);

      if (!doc.getElementById('es-edit-style')) {
        const st = doc.createElement('style');
        st.id = 'es-edit-style';
        st.textContent = '[data-es-hover]{outline:2px dashed rgba(37,99,235,.55)!important;outline-offset:2px;cursor:pointer;}'
                       + '[data-es-selected]{outline:2px solid #2563eb!important;outline-offset:2px;}';
        doc.head.appendChild(st);
      }

      doc.addEventListener('mouseover', (e) => {
        doc.querySelectorAll('[data-es-hover]').forEach(el => el.removeAttribute('data-es-hover'));
        const t = this.editableTarget(e.target);
        if (t && !t.hasAttribute('data-es-selected')) t.setAttribute('data-es-hover', '1');
      });

      doc.addEventListener('click', (e) => {
        const t = this.editableTarget(e.target);
        if (e.target.closest && e.target.closest('a')) e.preventDefault();
        if (!t) { if (this.sel.active) this.deselect(); return; }
        this.selectEl(t);
      }, true);

      // Edición directa escribiendo sobre el email (contenteditable)
      doc.addEventListener('input', (e) => {
        if (_selEl && e.target === _selEl) {
          this.sel.text = _selEl.innerText;
          this.scheduleSync();
        }
      });
    },

    initRowDrag(doc) {
      const self = this;
      if (doc.getElementById('es-drag-pill')) return;

      // Floating grip handle (fijo en la izquierda del iframe)
      const pill = doc.createElement('div');
      pill.id = 'es-drag-pill';
      pill.setAttribute('draggable', 'true');
      pill.title = 'Arrastrar para reordenar';
      pill.innerHTML = '<svg width="10" height="16" viewBox="0 0 10 16" fill="none" xmlns="http://www.w3.org/2000/svg"><circle cx="2.5" cy="2.5" r="1.5" fill="white"/><circle cx="7.5" cy="2.5" r="1.5" fill="white"/><circle cx="2.5" cy="8" r="1.5" fill="white"/><circle cx="7.5" cy="8" r="1.5" fill="white"/><circle cx="2.5" cy="13.5" r="1.5" fill="white"/><circle cx="7.5" cy="13.5" r="1.5" fill="white"/></svg>';
      pill.style.cssText = 'position:fixed;left:0;top:0;z-index:9999;width:24px;height:30px;background:#2563eb;color:#fff;border-radius:0 6px 6px 0;cursor:grab;display:flex;align-items:center;justify-content:center;opacity:0;transition:opacity .15s;pointer-events:auto;box-shadow:0 2px 10px rgba(37,99,235,.4);';
      doc.body.appendChild(pill);

      // Indicador de posición de drop
      const line = doc.createElement('div');
      line.id = 'es-drop-line';
      line.style.cssText = 'position:absolute;left:0;right:0;height:3px;background:#2563eb;z-index:9998;pointer-events:none;display:none;border-radius:2px;box-shadow:0 0 0 2px rgba(255,255,255,.8);';
      doc.body.appendChild(line);

      const getRows = () => {
        const inner = doc.querySelector('table > tbody > tr > td > table') ||
                      doc.querySelector('table > tr > td > table') ||
                      doc.querySelector('table table');
        if (!inner) return [];
        const tbody = inner.querySelector('tbody') || inner;
        return Array.from(tbody.querySelectorAll(':scope > tr'));
      };

      let hoveredRow = null, dragRow = null, dragging = false;

      doc.addEventListener('mousemove', (e) => {
        if (dragging) return;
        let found = null;
        for (const tr of getRows()) {
          const r = tr.getBoundingClientRect();
          if (e.clientY >= r.top && e.clientY <= r.bottom) { found = tr; break; }
        }
        if (found) {
          hoveredRow = found;
          const r = found.getBoundingClientRect();
          pill.style.top = Math.round(r.top + r.height / 2 - 15) + 'px';
          pill.style.opacity = '1';
        } else if (!pill.matches(':hover')) {
          pill.style.opacity = '0';
        }
      });
      doc.addEventListener('mouseleave', () => { if (!dragging) pill.style.opacity = '0'; });
      pill.addEventListener('mouseenter', () => pill.style.opacity = '1');

      const endDrag = () => {
        dragging = false;
        if (dragRow) { dragRow.style.opacity = ''; dragRow = null; }
        line.style.display = 'none';
        pill.style.opacity = '0';
        self.syncFromDoc(doc);
      };

      pill.addEventListener('dragstart', (e) => {
        if (!hoveredRow) { e.preventDefault(); return; }
        dragRow = hoveredRow;
        dragging = true;
        e.dataTransfer.effectAllowed = 'move';
        e.dataTransfer.setData('text/plain', 'es-row');
        requestAnimationFrame(() => { if (dragRow) dragRow.style.opacity = '.3'; });
      });
      pill.addEventListener('dragend', endDrag);

      doc.addEventListener('dragover', (e) => {
        if (!dragging || !dragRow) return;
        e.preventDefault();
        let target = null;
        for (const tr of getRows()) {
          if (tr === dragRow) continue;
          const r = tr.getBoundingClientRect();
          if (e.clientY >= r.top && e.clientY <= r.bottom) { target = tr; break; }
        }
        if (target) {
          const r = target.getBoundingClientRect();
          const before = e.clientY < r.top + r.height / 2;
          const scrollY = doc.documentElement.scrollTop || doc.body.scrollTop || 0;
          line.style.top = ((before ? r.top : r.bottom) + scrollY - 1.5) + 'px';
          line.style.display = 'block';
        } else {
          line.style.display = 'none';
        }
      });

      doc.addEventListener('drop', (e) => {
        if (!dragging || !dragRow) return;
        e.preventDefault();
        for (const tr of getRows()) {
          if (tr === dragRow) continue;
          const r = tr.getBoundingClientRect();
          if (e.clientY >= r.top && e.clientY <= r.bottom) {
            const before = e.clientY < r.top + r.height / 2;
            tr.parentNode.insertBefore(dragRow, before ? tr : tr.nextSibling);
            break;
          }
        }
        endDrag();
      });
    },

    syncFromDoc(doc) {
      if (!doc || !doc.documentElement) return;
      const clone = doc.documentElement.cloneNode(true);
      ['es-drag-pill', 'es-drop-line', 'es-edit-style'].forEach(id => {
        const el = clone.querySelector('#' + id);
        if (el) el.remove();
      });
      clone.querySelectorAll('[data-es-selected],[data-es-hover],[data-es-drop]').forEach(el => {
        el.removeAttribute('data-es-selected');
        el.removeAttribute('data-es-hover');
        el.removeAttribute('data-es-drop');
      });
      this.templateHtml = '<!DOCTYPE html>\n' + clone.outerHTML;
      this.scheduleSync();
    },

    dropBlockOnEmail(ev) {
      const blockId = ev.dataTransfer.getData('es-block');
      if (!blockId) return;
      ev.preventDefault();
      const frame = document.getElementById('es-preview-frame');
      const doc   = this.previewDoc();
      if (!doc || !frame) { this.insertBlock(blockId); return; }

      const blocks = {
        text:        `<tr><td style="background:#ffffff;padding:24px 40px;"><p data-editable="block-text" style="margin:0;color:#374151;font-size:16px;font-family:Arial,Helvetica,sans-serif;line-height:1.7;">Escribe aquí tu texto...</p></td></tr>`,
        image:       `<tr><td style="background:#ffffff;padding:24px 40px;text-align:center;"><img src="data:image/svg+xml,%3Csvg xmlns%3D'http%3A%2F%2Fwww.w3.org%2F2000%2Fsvg' width%3D'560' height%3D'200'%3E%3Crect width%3D'560' height%3D'200' fill%3D'%23f1f5f9' rx%3D'8'%2F%3E%3Ctext x%3D'280' y%3D'100' text-anchor%3D'middle' dominant-baseline%3D'middle' fill%3D'%2364748b' font-size%3D'16' font-family%3D'Arial'%3ETu Imagen%3C%2Ftext%3E%3C%2Fsvg%3E" alt="" data-editable="block-img" style="max-width:100%;border-radius:8px;display:block;margin:0 auto;" /></td></tr>`,
        cta:         `<tr><td style="background:#ffffff;padding:16px 40px 32px;text-align:center;"><a href="#" data-editable="block-cta" style="display:inline-block;background:#2563eb;color:#ffffff;font-family:Arial,sans-serif;font-size:15px;font-weight:700;text-decoration:none;padding:14px 36px;border-radius:8px;">Llamada a la acción</a></td></tr>`,
        divider:     `<tr><td style="background:#ffffff;padding:8px 40px;"><hr style="border:0;border-top:1px solid #e5e7eb;" /></td></tr>`,
        columns:     `<tr><td style="background:#ffffff;padding:24px 40px;"><table width="100%" cellpadding="0" cellspacing="0"><tr><td width="33%" valign="top" style="padding:8px;text-align:center;"><p data-editable="col1" style="margin:0;font-size:14px;color:#374151;font-family:Arial,sans-serif;line-height:1.6;">Columna 1...</p></td><td width="33%" valign="top" style="padding:8px;text-align:center;"><p data-editable="col2" style="margin:0;font-size:14px;color:#374151;font-family:Arial,sans-serif;line-height:1.6;">Columna 2...</p></td><td width="33%" valign="top" style="padding:8px;text-align:center;"><p data-editable="col3" style="margin:0;font-size:14px;color:#374151;font-family:Arial,sans-serif;line-height:1.6;">Columna 3...</p></td></tr></table></td></tr>`,
        testimonial: `<tr><td style="background:#f8f9fa;padding:32px 40px;text-align:center;"><blockquote style="margin:0;"><p data-editable="quote" style="font-size:18px;font-style:italic;color:#374151;font-family:Georgia,serif;line-height:1.7;margin:0 0 16px;">"Tu testimonio aquí."</p><cite data-editable="cite" style="font-size:13px;color:#6b7280;font-family:Arial,sans-serif;font-style:normal;">— Nombre · Empresa</cite></blockquote></td></tr>`,
        social:      `<tr><td style="background:#f8f9fa;padding:20px 40px;text-align:center;"><a href="#" style="display:inline-block;margin:0 6px;color:#6b7280;font-family:Arial,sans-serif;font-size:13px;text-decoration:none;">LinkedIn</a><a href="#" style="display:inline-block;margin:0 6px;color:#6b7280;font-family:Arial,sans-serif;font-size:13px;text-decoration:none;">Instagram</a><a href="#" style="display:inline-block;margin:0 6px;color:#6b7280;font-family:Arial,sans-serif;font-size:13px;text-decoration:none;">Facebook</a></td></tr>`,
        footer:      `<tr><td style="background:#1e293b;padding:32px 40px;text-align:center;"><p data-editable="footer-text" style="margin:0;color:rgba(255,255,255,.7);font-size:12px;font-family:Arial,sans-serif;line-height:1.7;">© ${new Date().getFullYear()} Tu Empresa. Todos los derechos reservados.</p></td></tr>`,
      };

      const snippet = blocks[blockId];
      if (!snippet) return;

      const frameRect = frame.getBoundingClientRect();
      const iScrollY  = frame.contentWindow ? (frame.contentWindow.scrollY || 0) : 0;
      const relY      = ev.clientY - frameRect.top + iScrollY;

      const inner = doc.querySelector('table > tbody > tr > td > table') ||
                    doc.querySelector('table > tr > td > table') ||
                    doc.querySelector('table table');
      if (!inner) { this.insertBlock(blockId); return; }

      const tbody = inner.querySelector('tbody') || inner;
      const rows  = Array.from(tbody.querySelectorAll(':scope > tr'));

      const tmp = document.createElement('div');
      tmp.innerHTML = '<table><tbody>' + snippet + '</tbody></table>';
      const newRow = tmp.querySelector('tr');
      if (!newRow) return;

      let inserted = false;
      for (const tr of rows) {
        const r    = tr.getBoundingClientRect();
        const trY  = r.top + iScrollY - frameRect.top;
        if (relY >= trY && relY <= trY + r.height) {
          const before = relY < trY + r.height / 2;
          tbody.insertBefore(newRow, before ? tr : tr.nextSibling);
          inserted = true;
          break;
        }
      }
      if (!inserted) tbody.appendChild(newRow);

      doc.__esBound = false;
      this.syncFromDoc(doc);
      this.$nextTick(() => { this.adjustIframeHeight(); this.bindPreviewInteractions(); });
    },

    editableTarget(node) {
      const TEXT_TAGS = ['P','H1','H2','H3','H4','BLOCKQUOTE','CITE','LI','SPAN','STRONG','EM'];
      let n = node;
      while (n && n.nodeType === 1 && n.tagName !== 'BODY' && n.tagName !== 'HTML') {
        if (n.tagName === 'IMG' || n.tagName === 'A') return n;
        if (TEXT_TAGS.includes(n.tagName)) return n;
        if (n.tagName === 'TD' || n.tagName === 'TR') return n.closest('tr') || n;
        n = n.parentElement;
      }
      return null;
    },

    selectEl(el) {
      const doc = this.previewDoc();
      if (!doc) return;
      doc.querySelectorAll('[data-es-selected],[data-es-hover]').forEach(x => { x.removeAttribute('data-es-selected'); x.removeAttribute('data-es-hover'); });
      if (_selEl && _selEl.getAttribute && _selEl.getAttribute('data-es-ce')) {
        _selEl.removeAttribute('contenteditable'); _selEl.removeAttribute('data-es-ce');
      }
      _selEl  = el;
      _selRow = el.closest('tr');
      el.setAttribute('data-es-selected', '1');

      const cs  = doc.defaultView.getComputedStyle(el);
      const tag = el.tagName;
      let type  = 'section';
      if (tag === 'IMG') type = 'image';
      else if (tag === 'A') type = 'cta';
      else if (tag !== 'TR' && tag !== 'TD') type = 'text';

      this.sel.type = type;
      this.sel.aiInstruction = '';

      if (type === 'text') {
        this.sel.text     = el.innerText;
        this.sel.color    = this.cssToHex(cs.color, '#374151');
        this.sel.fontSize = parseInt(cs.fontSize, 10) || 16;
        this.sel.align    = cs.textAlign === 'center' ? 'center' : (cs.textAlign === 'right' ? 'right' : 'left');
        this.sel.bold     = (parseInt(cs.fontWeight, 10) || 400) >= 600;
        const rawLh = parseFloat(cs.lineHeight);
        const fs    = parseInt(cs.fontSize, 10) || 16;
        this.sel.lineHeight = (rawLh && rawLh > 0) ? Math.round((rawLh / fs) * 10) / 10 : 1.7;
        this.sel.fontFamily = (cs.fontFamily || 'Arial').split(',')[0].replace(/['"]/g, '').trim();
        if (!el.getAttribute('contenteditable')) {
          el.setAttribute('contenteditable', 'true');
          el.setAttribute('data-es-ce', '1');
        }
      } else if (type === 'cta') {
        this.sel.text    = el.innerText;
        this.sel.href    = el.getAttribute('href') || '#';
        this.sel.color   = this.cssToHex(cs.color, '#ffffff');
        this.sel.bgColor = this.cssToHex(cs.backgroundColor, '#2563eb');
        this.sel.radius  = parseInt(cs.borderRadius, 10) || 0;
        this.sel.fontSize = parseInt(cs.fontSize, 10) || 15;
      } else if (type === 'image') {
        this.sel.imgSrc = el.getAttribute('src') || '';
        this.sel.alt    = el.getAttribute('alt') || '';
        this.sel.radius = parseInt(cs.borderRadius, 10) || 0;
        const w = (el.style.width || '').match(/(\d+)\s*%/);
        this.sel.widthPct = w ? parseInt(w[1], 10) : 100;
        const parentLink = el.closest('a');
        this.sel.imgHref = parentLink ? (parentLink.getAttribute('href') || '') : '';
      }

      const rowTd = _selRow ? _selRow.querySelector('td') : null;
      if (rowTd) {
        const tdCs = doc.defaultView.getComputedStyle(rowTd);
        this.sel.bgSection = this.cssToHex(tdCs.backgroundColor, '#ffffff');
        // Bg image
        const bgImg = rowTd.style.backgroundImage || '';
        const imgM  = bgImg.match(/url\(["']?([^"')]+)["']?\)/);
        this.sel.bgSectionImage  = imgM ? imgM[1] : '';
        this.sel.bgSectionType   = this.sel.bgSectionImage ? 'image' : 'color';
        this.sel.bgSectionPos    = rowTd.style.backgroundPosition || 'center center';
        this.sel.bgSectionSize   = rowTd.style.backgroundSize     || 'cover';
        this.sel.bgSectionRepeat = rowTd.style.backgroundRepeat === 'repeat';
        // Padding
        this.sel.paddingV = parseInt(rowTd.style.paddingTop  || tdCs.paddingTop,  10) || 24;
        this.sel.paddingH = parseInt(rowTd.style.paddingLeft || tdCs.paddingLeft, 10) || 40;
      } else {
        this.sel.bgSection = '#ffffff';
      }

      this.sel.active = true;
      this.editorTab  = 'select';
    },

    selTypeLabel() {
      return {text: 'Texto', cta: 'Botón / CTA', image: 'Imagen', section: 'Sección'}[this.sel.type] || 'Elemento';
    },

    deselect(sync = true) {
      const doc = this.previewDoc();
      if (doc) doc.querySelectorAll('[data-es-selected],[data-es-hover]').forEach(n => { n.removeAttribute('data-es-selected'); n.removeAttribute('data-es-hover'); });
      if (_selEl && _selEl.getAttribute && _selEl.getAttribute('data-es-ce')) {
        _selEl.removeAttribute('contenteditable'); _selEl.removeAttribute('data-es-ce');
      }
      _selEl = null; _selRow = null;
      this.sel.active = false; this.sel.type = '';
      if (sync) this.syncFromPreview();
    },

    cssToHex(c, fallback) {
      if (!c) return fallback;
      if (c.startsWith('#')) {
        return c.length === 4 ? '#' + c[1] + c[1] + c[2] + c[2] + c[3] + c[3] : c.slice(0, 7);
      }
      const m = c.match(/rgba?\(\s*(\d+)\s*,\s*(\d+)\s*,\s*(\d+)(?:\s*,\s*([\d.]+))?/);
      if (!m) return fallback;
      if (m[4] !== undefined && parseFloat(m[4]) === 0) return fallback; // transparente
      return '#' + [m[1], m[2], m[3]].map(v => (+v).toString(16).padStart(2, '0')).join('');
    },

    // ── APLICAR CAMBIOS AL ELEMENTO SELECCIONADO
    applySelText()  { if (_selEl) { _selEl.innerText = this.sel.text; this.scheduleSync(); } },
    applySelHref()  { if (_selEl) { _selEl.setAttribute('href', this.sel.href || '#'); this.scheduleSync(); } },
    applySelAlt()   { if (_selEl) { _selEl.setAttribute('alt', this.sel.alt || ''); this.scheduleSync(); } },
    applySelFont()  { if (_selEl) { _selEl.style.fontFamily = this.sel.fontFamily; this.scheduleSync(); } },
    applySelStyle(prop, val) {
      if (!_selEl) return;
      _selEl.style[prop] = val;
      this.scheduleSync();
      if (prop === 'width' || prop === 'fontSize') this.$nextTick(() => this.adjustIframeHeight());
    },
    applySelAlign(a) { this.sel.align = a; this.applySelStyle('textAlign', a); },
    toggleSelBold()  { this.sel.bold = !this.sel.bold; this.applySelStyle('fontWeight', this.sel.bold ? '700' : '400'); },

    applySectionBg(color) {
      if (!_selRow) return;
      _selRow.querySelectorAll(':scope > td').forEach(td => {
        td.style.background = color;
        td.style.backgroundImage = '';
        td.removeAttribute('background');
      });
      this.scheduleSync();
    },

    applySectionBgImage() {
      if (!_selRow) return;
      const img = this.sel.bgSectionImage;
      if (!img) {
        _selRow.querySelectorAll(':scope > td').forEach(td => {
          td.style.backgroundImage = ''; td.removeAttribute('background');
        });
      } else {
        const repeat = this.sel.bgSectionRepeat ? 'repeat' : 'no-repeat';
        _selRow.querySelectorAll(':scope > td').forEach(td => {
          td.style.backgroundImage = `url("${img}")`;
          td.style.backgroundPosition = this.sel.bgSectionPos || 'center center';
          td.style.backgroundSize = this.sel.bgSectionSize || 'cover';
          td.style.backgroundRepeat = repeat;
          td.setAttribute('background', img); // Outlook compat
        });
      }
      this.scheduleSync();
      this.$nextTick(() => this.adjustIframeHeight());
    },

    uploadSectionBgImage(ev) {
      const file = ev.target.files && ev.target.files[0];
      if (!file) return;
      this.fileToDataUrl(file, 1200).then(durl => {
        this.sel.bgSectionImage = durl;
        this.applySectionBgImage();
      });
      ev.target.value = '';
    },

    applySectionPadding() {
      if (!_selRow) return;
      const p = `${this.sel.paddingV}px ${this.sel.paddingH}px`;
      _selRow.querySelectorAll(':scope > td').forEach(td => { td.style.padding = p; });
      this.scheduleSync();
    },

    applySelImgHref() {
      if (!_selEl || _selEl.tagName !== 'IMG') return;
      const doc  = this.previewDoc();
      const href = (this.sel.imgHref || '').trim();
      let link   = _selEl.closest('a');
      if (href) {
        if (!link) {
          link = doc.createElement('a');
          link.href = href;
          _selEl.parentNode.insertBefore(link, _selEl);
          link.appendChild(_selEl);
        } else {
          link.href = href;
        }
      } else if (link) {
        link.parentNode.insertBefore(_selEl, link);
        link.remove();
      }
      this.scheduleSync();
    },

    insertIconBlock(iconId) {
      const icon = this.iconLibrary.find(i => i.id === iconId);
      if (!icon) return;
      const svg = icon.svg.replace(
        'stroke="currentColor"',
        'stroke="#2563eb"'
      ).replace('width="32" height="32"', 'width="48" height="48" style="display:inline-block;"');
      const snippet = `<tr><td style="background:#ffffff;padding:24px 40px;text-align:center;">${svg}</td></tr>`;
      this.deselect(false);
      this.insertRowHtml(snippet);
    },

    moveSection(dir) {
      if (!_selRow || !_selRow.parentElement) return;
      const sib = dir < 0 ? _selRow.previousElementSibling : _selRow.nextElementSibling;
      if (!sib) return;
      if (dir < 0) _selRow.parentElement.insertBefore(_selRow, sib);
      else _selRow.parentElement.insertBefore(sib, _selRow);
      this.scheduleSync();
      this.$nextTick(() => this.adjustIframeHeight());
    },

    duplicateSection() {
      if (!_selRow || !_selRow.parentElement) return;
      const clone = _selRow.cloneNode(true);
      [clone, ...clone.querySelectorAll('[data-es-selected],[data-es-hover],[data-es-ce]')].forEach(n => {
        if (!n.removeAttribute) return;
        n.removeAttribute('data-es-selected'); n.removeAttribute('data-es-hover');
        if (n.getAttribute && n.getAttribute('data-es-ce')) { n.removeAttribute('contenteditable'); n.removeAttribute('data-es-ce'); }
      });
      _selRow.parentElement.insertBefore(clone, _selRow.nextElementSibling);
      this.scheduleSync();
      this.$nextTick(() => this.adjustIframeHeight());
    },

    deleteSection() {
      if (!_selRow) return;
      const row = _selRow;
      this.deselect(false);
      row.remove();
      this.syncFromPreview();
      this.$nextTick(() => this.adjustIframeHeight());
    },

    replaceSelImage(ev) {
      const file = ev.target.files && ev.target.files[0];
      if (!file || !_selEl || _selEl.tagName !== 'IMG') return;
      this.fileToDataUrl(file, 1200).then(durl => {
        if (!_selEl) return;
        _selEl.setAttribute('src', durl);
        _selEl.removeAttribute('width'); _selEl.removeAttribute('height');
        this.sel.imgSrc = durl;
        this.scheduleSync();
        this.$nextTick(() => this.adjustIframeHeight());
      });
      ev.target.value = '';
    },

    fileToDataUrl(file, maxW) {
      // Reescala en cliente: los emails con base64 enormes pesan demasiado para envío real
      return new Promise((resolve) => {
        const reader = new FileReader();
        reader.onload = (e) => {
          const im = new Image();
          im.onload = () => {
            if (im.width <= maxW) { resolve(e.target.result); return; }
            const canvas = document.createElement('canvas');
            const ratio  = maxW / im.width;
            canvas.width  = maxW;
            canvas.height = Math.round(im.height * ratio);
            canvas.getContext('2d').drawImage(im, 0, 0, canvas.width, canvas.height);
            resolve(canvas.toDataURL(file.type === 'image/png' ? 'image/png' : 'image/jpeg', 0.85));
          };
          im.onerror = () => resolve(e.target.result);
          im.src = e.target.result;
        };
        reader.readAsDataURL(file);
      });
    },

    async rewriteSelection() {
      if (!_selEl || !this.sel.text.trim()) return;
      this.sel.aiLoading = true;
      this.sel.aiError   = '';
      try {
        const fd = new FormData();
        fd.append('text',        this.sel.text);
        fd.append('instruction', this.sel.aiInstruction || 'Mejora este texto para email marketing');
        fd.append('tone',        this.mode === 'brand' ? this.brand.tone : 'professional');
        const resp = await fetch('router.php?view=email_studio_panel&action=rewrite_block&ajax=1', {method: 'POST', body: fd, headers: {Accept: 'application/json'}});
        const data = await resp.json();
        if (data.ok && data.rewritten) {
          this.sel.text = data.rewritten;
          this.applySelText();
          if (data.used_ai === false) this.sel.aiError = 'Reescrito con el motor local (IA no disponible ahora mismo).';
        } else {
          this.sel.aiError = data.error || 'No se pudo reescribir el texto.';
        }
      } catch (e) {
        this.sel.aiError = 'Error de conexión al reescribir.';
      }
      this.sel.aiLoading = false;
    },

    // ── SINCRONIZACIÓN IFRAME → templateHtml
    scheduleSync() {
      clearTimeout(_syncTimer);
      _syncTimer = setTimeout(() => this.syncFromPreview(), 350);
    },

    syncFromPreview() {
      const doc = this.previewDoc();
      if (!doc || !doc.documentElement) return;
      const clone = doc.documentElement.cloneNode(true);
      const st = clone.querySelector('#es-edit-style');
      if (st) st.remove();
      clone.querySelectorAll('[data-es-selected],[data-es-hover],[data-es-ce]').forEach(n => {
        n.removeAttribute('data-es-selected'); n.removeAttribute('data-es-hover');
        if (n.getAttribute('data-es-ce')) { n.removeAttribute('contenteditable'); n.removeAttribute('data-es-ce'); }
      });
      _suppressRender = true;
      this.templateHtml = '<!DOCTYPE html>\n' + clone.outerHTML;
    },

    // ── ADAPTAR ESTILO DESDE LOGO O FIRMA
    currentSignature() {
      return (this.mode === 'brand' ? this.brand.signature : this.mode === 'url' ? this.url.signature : this.img.signature) || '';
    },

    extractFromSignature() {
      const html = this.extract.sigHtml || '';
      if (!html.trim()) return;
      const colors = this.extractColorsFromText(html);
      const fm = html.match(/font-family\s*:\s*([^;"'<>]+)/i);
      this.extract.font = fm ? fm[1].trim() : '';
      if (colors.length) this.extract.colors = colors;
      this.extract.applied = false;
    },

    extractColorsFromText(text) {
      const found = {};
      const re = /#([0-9a-fA-F]{6}|[0-9a-fA-F]{3})\b|rgba?\(\s*(\d+)\s*,\s*(\d+)\s*,\s*(\d+)/g;
      let m;
      while ((m = re.exec(text)) !== null) {
        let hex;
        if (m[1]) hex = m[1].length === 3 ? m[1].split('').map(c => c + c).join('') : m[1];
        else hex = [m[2], m[3], m[4]].map(v => Math.min(255, +v).toString(16).padStart(2, '0')).join('');
        hex = '#' + hex.toLowerCase();
        found[hex] = (found[hex] || 0) + 1;
      }
      return this.rankPalette(Object.entries(found).map(([hex, count]) => ({hex, count})));
    },

    rankPalette(entries) {
      const info = entries.map(({hex, count}) => {
        const r = parseInt(hex.slice(1, 3), 16), g = parseInt(hex.slice(3, 5), 16), b = parseInt(hex.slice(5, 7), 16);
        return {hex, count, r, g, b, sat: Math.max(r, g, b) - Math.min(r, g, b), lum: (r + g + b) / 3};
      }).filter(c => c.lum > 16 && c.lum < 242); // descarta casi-negro y casi-blanco
      const colored = info.filter(c => c.sat >= 24).sort((a, b) => (b.count * b.sat) - (a.count * a.sat));
      const neutral = info.filter(c => c.sat < 24).sort((a, b) => a.lum - b.lum);
      const out = [];
      for (const c of [...colored, ...neutral]) {
        if (out.length >= 3) break;
        const dup = out.some(o => Math.abs(o.r - c.r) + Math.abs(o.g - c.g) + Math.abs(o.b - c.b) < 60);
        if (!dup) out.push(c);
      }
      return out.map(c => c.hex);
    },

    extractFromLogoFile(ev) {
      const file = ev.target.files && ev.target.files[0];
      if (!file) return;
      const reader = new FileReader();
      reader.onload = (e) => {
        this.extract.logoPreview = e.target.result;
        const im = new Image();
        im.onload = () => {
          const w = 64, h = Math.max(1, Math.round(im.height * (w / Math.max(1, im.width))));
          const canvas = document.createElement('canvas');
          canvas.width = w; canvas.height = h;
          const ctx = canvas.getContext('2d');
          ctx.drawImage(im, 0, 0, w, h);
          let data;
          try { data = ctx.getImageData(0, 0, w, h).data; } catch (err) { return; }
          const buckets = {};
          for (let i = 0; i < data.length; i += 4) {
            if (data[i + 3] < 200) continue; // transparente
            const r = data[i], g = data[i + 1], b = data[i + 2];
            const key = ((r >> 4) << 8) | ((g >> 4) << 4) | (b >> 4);
            if (!buckets[key]) buckets[key] = {r: 0, g: 0, b: 0, n: 0};
            const bk = buckets[key];
            bk.r += r; bk.g += g; bk.b += b; bk.n++;
          }
          const entries = Object.values(buckets).map(bk => ({
            hex: '#' + [Math.round(bk.r / bk.n), Math.round(bk.g / bk.n), Math.round(bk.b / bk.n)].map(v => v.toString(16).padStart(2, '0')).join(''),
            count: bk.n,
          }));
          const pal = this.rankPalette(entries);
          if (pal.length) { this.extract.colors = pal; this.extract.applied = false; }
        };
        im.src = e.target.result;
      };
      reader.readAsDataURL(file);
      ev.target.value = '';
    },

    applyExtractedPalette() {
      const pal = this.extract.colors;
      if (!pal.length) return;
      this.deselect(false);
      // añade huecos a la paleta del editor si la extraída trae más colores
      for (let i = this.editorColors.length; i < pal.length && i < 3; i++) {
        this.editorColors.push({hex: i === 1 ? '#0f172a' : '#2563eb', name: i === 1 ? 'Secundario' : 'Acento'});
      }
      for (let i = 0; i < Math.min(pal.length, this.editorColors.length); i++) {
        if (this.editorColors[i].hex.toLowerCase() === pal[i].toLowerCase()) continue;
        this.applyColorChange(this.editorColors[i].hex, pal[i], i);
      }
      this.extract.applied = true;
    },

    insertSignatureBlock() {
      const sig = (this.extract.sigHtml || '').trim();
      if (!sig) return;
      this.deselect(false);
      this.insertRowHtml('<tr><td style="background:#ffffff;padding:24px 40px;">' + sig + '</td></tr>');
      this.extract.applied = true;
    },

    adjustIframeHeight() {
      const iframe = document.getElementById('es-preview-frame');
      if (!iframe) return;
      try {
        const h = iframe.contentWindow?.document?.body?.scrollHeight;
        if (h && h > 300) this.iframeHeight = Math.min(h + 40, 2400);
      } catch(e) {}
    },

    applyColorChange(oldHex, newHex, idx) {
      if (!oldHex || !newHex || !/^#[0-9a-fA-F]{6}$/.test(newHex)) return;
      const re = new RegExp(oldHex.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'), 'gi');
      this.templateHtml = this.templateHtml.replace(re, newHex);
      this.editorColors[idx].hex = newHex;
      this.$nextTick(() => this.updatePreview());
    },

    applyFontChange() {
      const fontRe = /font-family:[^;'"]+/gi;
      this.templateHtml = this.templateHtml.replace(fontRe, `font-family:${this.editorFont}`);
      this.$nextTick(() => this.updatePreview());
    },

    insertBlock(blockId) {
      const blocks = {
        text:        `<tr><td style="background:#ffffff;padding:24px 40px;"><p contenteditable="true" data-editable="block-text" style="margin:0;color:#374151;font-size:16px;font-family:Arial,Helvetica,sans-serif;line-height:1.7;">Escribe aquí tu texto...</p></td></tr>`,
        image:       `<tr><td style="background:#ffffff;padding:24px 40px;text-align:center;"><img src="data:image/svg+xml,%3Csvg%20xmlns%3D%22http%3A%2F%2Fwww.w3.org%2F2000%2Fsvg%22%20width%3D%22560%22%20height%3D%22280%22%20viewBox%3D%220%200%20560%20280%22%3E%3Crect%20width%3D%22560%22%20height%3D%22280%22%20fill%3D%22%23f1f5f9%22%20rx%3D%228%22%2F%3E%3Ctext%20x%3D%22280%22%20y%3D%22140%22%20text-anchor%3D%22middle%22%20dominant-baseline%3D%22middle%22%20fill%3D%22%2364748b%22%20font-family%3D%22Arial%2Csans-serif%22%20font-size%3D%2218%22%3ETu%20Imagen%3C%2Ftext%3E%3C%2Fsvg%3E" alt="" data-editable="block-img" style="max-width:100%;border-radius:8px;display:block;margin:0 auto;" /></td></tr>`,
        cta:         `<tr><td style="background:#ffffff;padding:16px 40px 32px;text-align:center;"><a href="#" data-editable="block-cta" style="display:inline-block;background:#2563eb;color:#ffffff;font-family:Arial,sans-serif;font-size:15px;font-weight:700;text-decoration:none;padding:14px 36px;border-radius:8px;">Llamada a la acción</a></td></tr>`,
        divider:     `<tr><td style="background:#ffffff;padding:8px 40px;"><hr style="border:0;border-top:1px solid #e5e7eb;" /></td></tr>`,
        columns:     `<tr><td style="background:#ffffff;padding:24px 40px;"><table width="100%" cellpadding="0" cellspacing="0"><tr><td width="33%" valign="top" style="padding:8px;text-align:center;"><p data-editable="col1" style="margin:0;font-size:14px;color:#374151;font-family:Arial,sans-serif;line-height:1.6;">Columna 1. Edita este texto...</p></td><td width="33%" valign="top" style="padding:8px;text-align:center;"><p data-editable="col2" style="margin:0;font-size:14px;color:#374151;font-family:Arial,sans-serif;line-height:1.6;">Columna 2. Edita este texto...</p></td><td width="33%" valign="top" style="padding:8px;text-align:center;"><p data-editable="col3" style="margin:0;font-size:14px;color:#374151;font-family:Arial,sans-serif;line-height:1.6;">Columna 3. Edita este texto...</p></td></tr></table></td></tr>`,
        testimonial: `<tr><td style="background:#f8f9fa;padding:32px 40px;text-align:center;"><blockquote style="margin:0;"><p data-editable="quote" style="font-size:18px;font-style:italic;color:#374151;font-family:Georgia,serif;line-height:1.7;margin:0 0 16px;">"Texto del testimonio aquí. Un cliente satisfecho comparte su experiencia."</p><cite data-editable="cite" style="font-size:13px;color:#6b7280;font-family:Arial,sans-serif;font-style:normal;">— Nombre del cliente, Cargo · Empresa</cite></blockquote></td></tr>`,
        social:      `<tr><td style="background:#f8f9fa;padding:20px 40px;text-align:center;"><a href="#" style="display:inline-block;margin:0 6px;color:#6b7280;font-family:Arial,sans-serif;font-size:13px;text-decoration:none;">LinkedIn</a><a href="#" style="display:inline-block;margin:0 6px;color:#6b7280;font-family:Arial,sans-serif;font-size:13px;text-decoration:none;">Instagram</a><a href="#" style="display:inline-block;margin:0 6px;color:#6b7280;font-family:Arial,sans-serif;font-size:13px;text-decoration:none;">Facebook</a><a href="#" style="display:inline-block;margin:0 6px;color:#6b7280;font-family:Arial,sans-serif;font-size:13px;text-decoration:none;">Twitter/X</a></td></tr>`,
        footer:      `<tr><td style="background:#1e293b;padding:32px 40px;text-align:center;"><p data-editable="footer-text" style="margin:0;color:rgba(255,255,255,0.7);font-size:12px;font-family:Arial,sans-serif;line-height:1.7;">© ${new Date().getFullYear()} Tu Empresa. Todos los derechos reservados.<br/><a href="#" style="color:rgba(255,255,255,0.5);text-decoration:underline;">Darse de baja</a></p></td></tr>`,
      };

      const snippet = blocks[blockId];
      if (!snippet) return;
      this.deselect(false);
      this.insertRowHtml(snippet);
    },

    insertRowHtml(snippet) {
      // Inserta la fila antes del último </table> (la tabla wrapper del email)
      const marker  = '</table>';
      const lastIdx = this.templateHtml.lastIndexOf(marker);
      if (lastIdx > -1) {
        this.templateHtml = this.templateHtml.slice(0, lastIdx) + snippet + this.templateHtml.slice(lastIdx);
      } else {
        this.templateHtml += snippet;
      }
    },

    // ── REWRITE
    async rewriteText() {
      if (!this.rewriteOriginal.trim()) return;
      this.rewriteLoading = true;
      this.rewriteResult  = '';
      this.rewriteError   = '';
      try {
        const fd = new FormData();
        fd.append('text',        this.rewriteOriginal);
        fd.append('instruction', this.rewriteInstruction);
        fd.append('tone',        this.mode === 'brand' ? this.brand.tone : 'professional');
        const resp = await fetch('router.php?view=email_studio_panel&action=rewrite_block&ajax=1', {method: 'POST', body: fd, headers: {Accept: 'application/json'}});
        const data = await resp.json();
        if (data.ok) {
          this.rewriteResult = data.rewritten;
          if (data.used_ai === false) this.rewriteError = 'Reescrito con el motor local (IA no disponible ahora mismo).';
        } else {
          this.rewriteError = data.error || 'No se pudo reescribir el texto.';
        }
      } catch(e) {
        this.rewriteError = 'Error de conexión al reescribir.';
      }
      this.rewriteLoading = false;
    },

    // ── EXPORT
    copyHtml() {
      const clean = this.cleanHtmlForExport();
      navigator.clipboard.writeText(clean).then(() => {
        this.showCopySuccess = true;
        setTimeout(() => this.showCopySuccess = false, 2500);
      });
    },

    downloadHtml() {
      const clean = this.cleanHtmlForExport();
      const blob  = new Blob([clean], {type: 'text/html;charset=utf-8'});
      const url   = URL.createObjectURL(blob);
      const a     = document.createElement('a');
      a.href = url;
      const brand = (this.mode === 'brand' ? this.brand.name : 'email').toLowerCase().replace(/\s+/g, '_').replace(/[^a-z0-9_]/g, '') || 'email';
      const date  = new Date().toISOString().slice(0, 10);
      a.download = `email_${brand}_${date}.html`;
      a.click();
      URL.revokeObjectURL(url);
    },

    printEmail() {
      const clean = this.cleanHtmlForExport();
      const win   = window.open('', '_blank');
      if (!win) return;
      win.document.write(clean);
      win.document.close();
      win.focus();
      setTimeout(() => { win.print(); win.close(); }, 500);
    },

    cleanHtmlForExport() {
      return this.templateHtml
        .replace(/\s*contenteditable="[^"]*"/gi, '')
        .replace(/\s*data-editable="[^"]*"/gi, '')
        .replace(/\s*data-es-selected="[^"]*"/gi, '')
        .replace(/\s*data-es-hover="[^"]*"/gi, '')
        .replace(/\s*data-es-ce="[^"]*"/gi, '')
        .replace(/<div[^>]+id="es-drag-pill"[^>]*>[\s\S]*?<\/div>/gi, '')
        .replace(/<div[^>]+id="es-drop-line"[^>]*>[\s\S]*?<\/div>/gi, '')
        .replace(/<style[^>]+id="es-edit-style"[^>]*>[\s\S]*?<\/style>/gi, '');
    },

    // ── SAVE
    async saveTemplate() {
      if (!this.saveName.trim() || this.saveSaving) return;
      this.saveError  = '';
      this.saveSaving = true;

      // Con una plantilla ya cargada (templateId) y sin marcar "guardar como
      // nueva", se ACTUALIZA esa misma plantilla en vez de insertar una copia.
      const isUpdate = !!this.templateId && !this.saveAsNew;
      const action    = isUpdate ? 'update_template' : 'save_template';

      const fd = new FormData();
      if (isUpdate) fd.append('id', this.templateId);
      fd.append('name',         this.saveName.trim());
      fd.append('category',     this.saveCategory);
      fd.append('html_content', this.cleanHtmlForExport());
      fd.append('brand_name',   this.mode === 'brand' ? this.brand.name : '');
      fd.append('subject_line', this.mode === 'brand' ? this.brand.subject : '');
      fd.append('creation_mode',this.mode);
      fd.append('colors_json',  JSON.stringify(this.editorColors));
      try {
        const resp = await fetch(`router.php?view=email_studio_panel&action=${action}&ajax=1`, {method: 'POST', body: fd, headers: {Accept: 'application/json'}});
        const data = await resp.json();
        if (data.ok) {
          if (!isUpdate && data.id) this.templateId = data.id;
          this.saveAsNew        = false;
          this.showSaveModal    = false;
          this.showSaveSuccess  = true;
          setTimeout(() => this.showSaveSuccess = false, 3000);
        } else {
          this.saveError = data.error || 'No se pudo guardar la plantilla.';
        }
      } catch(e) {
        this.saveError = 'Error de conexión al guardar.';
      }
      this.saveSaving = false;
    },

    // ── REGENERATE
    confirmRegenerate() { this.showRegenerateConfirm = true; },

    async regenerateEmail() {
      this.showRegenerateConfirm = false;
      // Append instructions to existing form and re-generate
      if (this.mode === 'brand') {
        this.brand.message = this.brand.message + '\n\nInstrucción adicional: ' + this.regenerateInstructions;
      } else if (this.mode === 'url') {
        this.url.instructions = this.url.instructions + '\n\nCambios: ' + this.regenerateInstructions;
      } else {
        this.img.instructions = (this.img.instructions || '') + '\nCambios: ' + this.regenerateInstructions;
      }
      this.regenerateInstructions = '';
      await this.generate();
    },

  }); // end factory

  window.emailStudio = factory;
  window.crmAlpineFactory('emailStudio', factory);
})();
</script>
<script data-fragment-script="es-guide-steps-panel">
window.esGuideSteps = window.esGuideSteps || {};
window.esGuideSteps.panel = [
  { sel: null, title: 'Email Studio', text: 'Generador visual de plantillas de email HTML con IA y neuromarketing integrado: crea una campaña desde tu marca, desde una URL o clonando un diseño de referencia, y termina con un editor visual de arrastrar y soltar.' },
  { sel: '#es-guide-card-marca', title: 'Identidad Visual', text: 'Sube tu logo y colores de marca (o descríbelos) para que la IA genere un email alineado con tu identidad visual desde cero.' },
  { sel: '#es-guide-card-url', title: 'Sincronización Web', text: 'Pega la URL de tu web y describe qué quieres comunicar: la IA extrae colores, tipografía y tono de marca automáticamente de tu propia página.' },
  { sel: '#es-guide-card-imagen', title: 'Ingeniería Inversa', text: 'Sube una captura de un email que te guste como referencia visual y la IA lo adapta completamente a tu marca y tu mensaje.' },
  { sel: '#es-guide-card-plantilla', title: 'Desde Plantilla', text: 'Elige una plantilla ya diseñada de tu galería guardada y personalízala con tus propios textos e imágenes, sin partir de cero.' },
  { sel: '#es-guide-formato', title: 'Formato y estructura', text: 'Elige el tamaño del email (ancho en píxeles) con una previsualización a escala de cómo se verá en la pantalla del lector. También puedes crear y reutilizar formatos personalizados propios.' },
  { sel: '#es-guide-editor-tabs', title: 'Editor visual', text: 'Una vez generado el email entras al editor: «Selección» edita el elemento que hayas clicado en la vista previa (texto, botón o imagen), «Diseño» ajusta colores y estilos globales, «Bloques» añade nuevas secciones arrastrándolas al email, y «Texto» reescribe contenido completo con IA.' },
  { sel: '#es-guide-preview', title: 'Vista previa responsive', text: 'Cambia entre Escritorio, Tablet y Móvil para comprobar cómo se ve el email en cada tamaño de pantalla antes de enviarlo. Haz clic sobre cualquier elemento de la vista previa para seleccionarlo y editarlo en el panel de la izquierda.' },
  { sel: '#es-guide-guardar', title: 'Guardar plantilla', text: 'Guarda el email como plantilla reutilizable en tu galería («Plantillas guardadas»). Si abriste una plantilla existente para editarla, puedes actualizarla o guardarla como una copia nueva sin sobrescribir la original.' },
  { sel: '#es-guide-plantillas', title: 'Plantillas guardadas', text: 'Accede a la galería de todas tus plantillas guardadas, con filtros por categoría y modo de creación, para reutilizarlas, duplicarlas o descargarlas en cualquier momento.' },
  { sel: '#es-guide-nuevo', title: 'Nuevo email', text: 'Descarta el email actual y vuelve a la pantalla inicial para empezar uno nuevo desde cualquiera de los 4 modos de creación.' }
];
</script>
<?= es_guide_engine_js() ?>
