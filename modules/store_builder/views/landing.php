<?php
/**
 * Store Builder - Landing modular (fase visual editable)
 */

if (!function_exists('sb_default_sections')) {
    function sb_default_sections(): array
    {
        return [
            'hero' => [
                'eyebrow' => 'ECOMMERCE VISUAL EN TU CRM',
                'title' => 'Diseña una tienda limpia y vendible sin salir de NEXGestión',
                'subtitle' => 'Header, hero, bloques de producto, banners y pie de página editables.',
                'cta_primary' => 'Empezar demo',
                'cta_secondary' => 'Ver estructura',
                'hero_image' => 'https://images.unsplash.com/photo-1556740749-887f6717d7e4?w=1400&q=80&auto=format&fit=crop',
            ],
            'metrics' => [
                ['value' => '+42%', 'label' => 'CTR en CTA'],
                ['value' => '3.1x', 'label' => 'Más conversión'],
                ['value' => '< 1h', 'label' => 'Setup inicial'],
            ],
            'products' => [
                ['name' => 'Auriculares Wave Pro', 'price' => '89,00 €', 'tag' => 'Audio', 'desc' => 'Cancelación de ruido, batería de 30h y carga rápida USB-C.', 'img' => 'https://images.unsplash.com/photo-1505740420928-5e560c06d30e?w=900&q=80&auto=format&fit=crop'],
                ['name' => 'Smartwatch Flow S', 'price' => '129,00 €', 'tag' => 'Wearables', 'desc' => 'Pantalla AMOLED, monitor de salud y resistencia al agua.', 'img' => 'https://images.unsplash.com/photo-1523275335684-37898b6baf30?w=900&q=80&auto=format&fit=crop'],
                ['name' => 'Mochila Urban Tech', 'price' => '54,90 €', 'tag' => 'Accesorios', 'desc' => 'Compartimento para portátil de 16\" y bolsillo antirrobo.', 'img' => 'https://images.unsplash.com/photo-1491637639811-60e2756cc1c7?w=900&q=80&auto=format&fit=crop'],
                ['name' => 'Teclado Compact MX', 'price' => '74,00 €', 'tag' => 'Oficina', 'desc' => 'Formato 75%, switches silenciosos y triple Bluetooth.', 'img' => 'https://images.unsplash.com/photo-1511467687858-23d96c32e4ae?w=900&q=80&auto=format&fit=crop'],
            ],
            'promo' => [
                'title' => 'Campañas de temporada listas para editar',
                'text' => 'Define promociones, tarjetas de producto, copys y botones desde bloques.',
                'cta_primary' => 'Crear campaña',
                'cta_secondary' => 'Duplicar sección',
            ],
            'testimonials' => [
                ['quote' => 'Montamos una landing de venta en una tarde y pudimos lanzar anuncios al día siguiente.', 'author' => 'Laura M. · Retail Manager'],
                ['quote' => 'El diseño es consistente y el equipo comercial ya no depende de cambios manuales en frontend.', 'author' => 'Javier C. · Operaciones'],
            ],
            'footer' => [
                'brand' => 'Store Builder',
                'text' => 'Módulo externo portable · Fase landing modular',
            ],
        ];
    }
}

if (!function_exists('sb_load_sections')) {
    function sb_load_sections(PDO $pdo): array
    {
        $sections = sb_default_sections();
        try {
            $stmt = $pdo->query('SELECT section_key, content_json FROM mod_store_builder_sections');
            $rows = $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
            foreach ($rows as $row) {
                $key = strtolower(trim((string) ($row['section_key'] ?? '')));
                if ($key === '' || !array_key_exists($key, $sections)) {
                    continue;
                }
                $decoded = json_decode((string) ($row['content_json'] ?? ''), true);
                if (is_array($decoded)) {
                    $sections[$key] = $decoded;
                }
            }
        } catch (Throwable $e) {
            error_log('store_builder load_sections: ' . $e->getMessage());
        }
        return $sections;
    }
}

$isManager = isset($gestor_modulos, $current_group_id)
    ? $gestor_modulos->tienePermiso('store_builder', 'store_builder_landing.ver', (int) $current_group_id)
    : true;
$sections = sb_load_sections($pdo);
$hero = is_array($sections['hero'] ?? null) ? $sections['hero'] : [];
$metrics = is_array($sections['metrics'] ?? null) ? $sections['metrics'] : [];
$products = is_array($sections['products'] ?? null) ? $sections['products'] : [];
$promo = is_array($sections['promo'] ?? null) ? $sections['promo'] : [];
$testimonials = is_array($sections['testimonials'] ?? null) ? $sections['testimonials'] : [];
$footer = is_array($sections['footer'] ?? null) ? $sections['footer'] : [];
?>

<div class="min-h-screen bg-slate-50 text-slate-900 font-sans selection:bg-tertiary/20">
    <?php if ($isManager): ?>
        <div class="fixed bottom-6 right-6 z-50">
            <!-- Botón flotante -->
            <button onclick="document.getElementById('sb-admin-panel').classList.toggle('hidden'); document.getElementById('sb-admin-icon-open').classList.toggle('hidden'); document.getElementById('sb-admin-icon-close').classList.toggle('hidden');" class="flex items-center justify-center h-14 w-14 rounded-full bg-primary text-white shadow-xl hover:scale-105 hover:shadow-2xl transition-all duration-300 border border-white/10 ring-4 ring-primary/20 backdrop-blur-md">
                <svg id="sb-admin-icon-open" class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6V4m0 2a2 2 0 100 4m0-4a2 2 0 110 4m-6 8a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4m6 6v10m6-2a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4"></path></svg>
                <svg id="sb-admin-icon-close" class="w-6 h-6 hidden" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
            </button>

            <!-- Menú panel -->
            <div id="sb-admin-panel" class="hidden absolute bottom-16 right-0 mb-4 w-[90vw] max-w-[400px] max-h-[80vh] overflow-y-auto rounded-2xl border border-white/40 bg-white/90 backdrop-blur-xl shadow-2xl p-5 origin-bottom-right transition-all">
                <div class="mb-4 pb-3 border-b border-secondary/10 flex items-center justify-between">
                    <div>
                        <span class="label-mono text-[10px] text-tertiary font-bold tracking-wider">STORE BUILDER</span>
                        <h3 class="text-sm font-bold text-primary mt-0.5">Modo Edición Landing</h3>
                    </div>
                </div>

                <div class="space-y-6">
                    <form class="space-y-3" onsubmit="return sbSaveSection(event, 'hero')">
                        <div class="flex items-center gap-2 mb-1">
                            <div class="w-2 h-2 rounded-full bg-blue-500"></div>
                            <p class="text-xs font-semibold text-primary">Hero Section</p>
                        </div>
                        <input id="sb-hero-title" class="w-full h-10 px-3 rounded-lg border border-secondary/20 bg-white/50 text-sm focus:ring-2 focus:ring-tertiary/50 transition-all" value="<?php echo s((string) ($hero['title'] ?? '')); ?>" placeholder="Título hero">
                        <input id="sb-hero-subtitle" class="w-full h-10 px-3 rounded-lg border border-secondary/20 bg-white/50 text-sm focus:ring-2 focus:ring-tertiary/50 transition-all" value="<?php echo s((string) ($hero['subtitle'] ?? '')); ?>" placeholder="Subtítulo hero">
                        <div class="flex gap-2 pt-1">
                            <button class="flex-1 h-9 rounded-lg bg-primary hover:bg-primary/90 text-white text-xs font-medium transition-colors">Guardar Hero</button>
                            <button type="button" class="h-9 px-3 rounded-lg border border-secondary/20 hover:bg-secondary/5 text-xs text-secondary font-medium transition-colors" onclick="sbResetSection('hero')">Reset</button>
                        </div>
                    </form>

                    <form class="space-y-3" onsubmit="return sbSaveSection(event, 'promo')">
                        <div class="flex items-center gap-2 mb-1">
                            <div class="w-2 h-2 rounded-full bg-purple-500"></div>
                            <p class="text-xs font-semibold text-primary">Promo Banner</p>
                        </div>
                        <input id="sb-promo-title" class="w-full h-10 px-3 rounded-lg border border-secondary/20 bg-white/50 text-sm focus:ring-2 focus:ring-tertiary/50 transition-all" value="<?php echo s((string) ($promo['title'] ?? '')); ?>" placeholder="Título promo">
                        <input id="sb-promo-text" class="w-full h-10 px-3 rounded-lg border border-secondary/20 bg-white/50 text-sm focus:ring-2 focus:ring-tertiary/50 transition-all" value="<?php echo s((string) ($promo['text'] ?? '')); ?>" placeholder="Texto promo">
                        <div class="flex gap-2 pt-1">
                            <button class="flex-1 h-9 rounded-lg bg-primary hover:bg-primary/90 text-white text-xs font-medium transition-colors">Guardar Promo</button>
                            <button type="button" class="h-9 px-3 rounded-lg border border-secondary/20 hover:bg-secondary/5 text-xs text-secondary font-medium transition-colors" onclick="sbResetSection('promo')">Reset</button>
                        </div>
                    </form>

                    <form class="space-y-3" onsubmit="return sbSaveSection(event, 'footer')">
                        <div class="flex items-center gap-2 mb-1">
                            <div class="w-2 h-2 rounded-full bg-emerald-500"></div>
                            <p class="text-xs font-semibold text-primary">Footer</p>
                        </div>
                        <input id="sb-footer-brand" class="w-full h-10 px-3 rounded-lg border border-secondary/20 bg-white/50 text-sm focus:ring-2 focus:ring-tertiary/50 transition-all" value="<?php echo s((string) ($footer['brand'] ?? '')); ?>" placeholder="Marca">
                        <input id="sb-footer-text" class="w-full h-10 px-3 rounded-lg border border-secondary/20 bg-white/50 text-sm focus:ring-2 focus:ring-tertiary/50 transition-all" value="<?php echo s((string) ($footer['text'] ?? '')); ?>" placeholder="Texto footer">
                        <div class="flex gap-2 pt-1">
                            <button class="flex-1 h-9 rounded-lg bg-primary hover:bg-primary/90 text-white text-xs font-medium transition-colors">Guardar Footer</button>
                            <button type="button" class="h-9 px-3 rounded-lg border border-secondary/20 hover:bg-secondary/5 text-xs text-secondary font-medium transition-colors" onclick="sbResetSection('footer')">Reset</button>
                        </div>
                    </form>

                    <form class="space-y-3" onsubmit="return sbSaveSection(event, 'metrics')">
                        <div class="flex items-center justify-between mb-1">
                            <div class="flex items-center gap-2">
                                <div class="w-2 h-2 rounded-full bg-orange-500"></div>
                                <p class="text-xs font-semibold text-primary">Metrics</p>
                            </div>
                            <button type="button" class="text-[10px] text-tertiary font-medium hover:underline" onclick="sbAddRow('metrics')">+ Añadir</button>
                        </div>
                        <div id="sb-metrics-list" class="space-y-2"></div>
                        <div class="flex gap-2 pt-1">
                            <button class="flex-1 h-9 rounded-lg bg-primary hover:bg-primary/90 text-white text-xs font-medium transition-colors">Guardar Metrics</button>
                            <button type="button" class="h-9 px-3 rounded-lg border border-secondary/20 hover:bg-secondary/5 text-xs text-secondary font-medium transition-colors" onclick="sbResetSection('metrics')">Reset</button>
                        </div>
                    </form>

                    <form class="space-y-3" onsubmit="return sbSaveSection(event, 'products')">
                        <div class="flex items-center justify-between mb-1">
                            <div class="flex items-center gap-2">
                                <div class="w-2 h-2 rounded-full bg-pink-500"></div>
                                <p class="text-xs font-semibold text-primary">Products</p>
                            </div>
                            <button type="button" class="text-[10px] text-tertiary font-medium hover:underline" onclick="sbAddRow('products')">+ Añadir</button>
                        </div>
                        <div id="sb-products-list" class="space-y-2 max-h-[300px] overflow-y-auto pr-1"></div>
                        <div class="flex gap-2 pt-1">
                            <button class="flex-1 h-9 rounded-lg bg-primary hover:bg-primary/90 text-white text-xs font-medium transition-colors">Guardar Products</button>
                            <button type="button" class="h-9 px-3 rounded-lg border border-secondary/20 hover:bg-secondary/5 text-xs text-secondary font-medium transition-colors" onclick="sbResetSection('products')">Reset</button>
                        </div>
                    </form>

                    <form class="space-y-3" onsubmit="return sbSaveSection(event, 'testimonials')">
                        <div class="flex items-center justify-between mb-1">
                            <div class="flex items-center gap-2">
                                <div class="w-2 h-2 rounded-full bg-yellow-500"></div>
                                <p class="text-xs font-semibold text-primary">Testimonials</p>
                            </div>
                            <button type="button" class="text-[10px] text-tertiary font-medium hover:underline" onclick="sbAddRow('testimonials')">+ Añadir</button>
                        </div>
                        <div id="sb-testimonials-list" class="space-y-2"></div>
                        <div class="flex gap-2 pt-1">
                            <button class="flex-1 h-9 rounded-lg bg-primary hover:bg-primary/90 text-white text-xs font-medium transition-colors">Guardar Testimonials</button>
                            <button type="button" class="h-9 px-3 rounded-lg border border-secondary/20 hover:bg-secondary/5 text-xs text-secondary font-medium transition-colors" onclick="sbResetSection('testimonials')">Reset</button>
                        </div>
                    </form>

                    <form class="pt-4 border-t border-secondary/10" onsubmit="return sbResetDemo(event)">
                        <button class="w-full h-10 rounded-lg border border-red-500/30 text-red-600 hover:bg-red-50 text-xs font-semibold transition-colors flex items-center justify-center gap-2">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"></path></svg>
                            Restaurar Demo Original
                        </button>
                    </form>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <header class="sticky top-0 z-40 bg-white/70 backdrop-blur-xl border-b border-white/20 shadow-xs">
        <div class="mx-auto max-w-[1200px] px-6 h-20 flex items-center justify-between gap-4">
            <div class="flex items-center gap-3">
                <div class="h-10 w-10 rounded-xl bg-gradient-to-br from-primary to-primary/80 text-white flex items-center justify-center text-sm font-bold shadow-lg shadow-primary/20">
                    SB
                </div>
                <div class="leading-tight">
                    <p class="text-primary font-extrabold tracking-tight text-lg"><?php echo s((string) ($footer['brand'] ?? 'Store Builder')); ?></p>
                    <p class="text-[10px] uppercase tracking-wider text-secondary font-medium">Premium Storefront</p>
                </div>
            </div>
            <nav class="hidden md:flex items-center gap-8">
                <a href="#" class="text-sm font-medium text-primary hover:text-tertiary transition-colors">Inicio</a>
                <a href="#" class="text-sm font-medium text-secondary hover:text-primary transition-colors">Catálogo</a>
                <a href="#" class="text-sm font-medium text-secondary hover:text-primary transition-colors">Colecciones</a>
                <a href="#" class="text-sm font-medium text-secondary hover:text-primary transition-colors">Contacto</a>
            </nav>
            <div class="flex items-center gap-3">
                <button class="hidden sm:block h-10 px-5 rounded-xl text-sm font-medium text-secondary hover:text-primary transition-colors">Iniciar sesión</button>
                <button class="h-10 px-6 rounded-xl bg-primary hover:bg-primary/90 text-white text-sm font-semibold shadow-md shadow-primary/10 hover:shadow-lg hover:-translate-y-0.5 transition-all">Crear cuenta</button>
            </div>
        </div>
    </header>

    <section class="relative overflow-hidden bg-white">
        <div class="absolute top-0 right-0 -translate-y-12 translate-x-1/3 w-[800px] h-[800px] bg-tertiary/5 rounded-full blur-3xl pointer-events-none"></div>
        <div class="absolute bottom-0 left-0 translate-y-1/3 -translate-x-1/3 w-[600px] h-[600px] bg-primary/5 rounded-full blur-3xl pointer-events-none"></div>

        <div class="mx-auto max-w-[1200px] px-6 pt-20 pb-24 grid grid-cols-1 lg:grid-cols-2 gap-12 lg:gap-8 items-center relative z-10">
            <div class="max-w-xl">
                <div class="inline-flex items-center gap-2 px-3 py-1.5 rounded-full bg-tertiary/10 text-tertiary text-[11px] font-bold tracking-widest uppercase mb-6 border border-tertiary/20">
                    <span class="relative flex h-2 w-2">
                      <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-tertiary opacity-75"></span>
                      <span class="relative inline-flex rounded-full h-2 w-2 bg-tertiary"></span>
                    </span>
                    <?php echo s((string) ($hero['eyebrow'] ?? '')); ?>
                </div>
                <h1 class="text-5xl md:text-6xl font-extrabold text-primary leading-[1.1] tracking-tight mb-6">
                    <?php echo s((string) ($hero['title'] ?? '')); ?>
                </h1>
                <p class="text-lg text-secondary leading-relaxed mb-8">
                    <?php echo s((string) ($hero['subtitle'] ?? '')); ?>
                </p>
                <div class="flex flex-wrap items-center gap-4">
                    <button class="h-12 px-8 rounded-xl bg-tertiary hover:bg-tertiary/90 text-white text-base font-semibold shadow-xl shadow-tertiary/20 hover:shadow-2xl hover:-translate-y-1 transition-all duration-300">
                        <?php echo s((string) ($hero['cta_primary'] ?? 'Empezar')); ?>
                    </button>
                    <button class="h-12 px-8 rounded-xl bg-white border-2 border-secondary/20 hover:border-primary text-primary text-base font-semibold shadow-xs hover:shadow-md transition-all duration-300">
                        <?php echo s((string) ($hero['cta_secondary'] ?? 'Ver')); ?>
                    </button>
                </div>
                
                <div class="mt-12 pt-8 border-t border-secondary/10 grid grid-cols-3 gap-6">
                    <?php foreach ($metrics as $m): ?>
                        <div>
                            <p class="text-3xl font-extrabold text-primary tracking-tight"><?php echo s((string) ($m['value'] ?? '')); ?></p>
                            <p class="text-xs font-medium text-secondary mt-1"><?php echo s((string) ($m['label'] ?? '')); ?></p>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
            
            <div class="relative lg:h-[600px] flex items-center justify-center perspective-1000">
                <div class="relative w-full aspect-square lg:aspect-auto lg:h-full max-h-[600px] rounded-[2rem] overflow-hidden shadow-2xl shadow-primary/10 border-8 border-white bg-white transform -rotate-2 hover:rotate-0 transition-transform duration-700 ease-out">
                    <img src="<?php echo s((string) ($hero['hero_image'] ?? '')); ?>" alt="Store preview" class="w-full h-full object-cover">
                    <div class="absolute bottom-6 left-6 right-6 p-4 rounded-xl bg-white/80 backdrop-blur-md border border-white/50 shadow-xl">
                        <div class="flex items-center gap-4">
                            <div class="w-12 h-12 rounded-full bg-emerald-100 flex items-center justify-center text-emerald-600">
                                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"></path></svg>
                            </div>
                            <div>
                                <p class="text-sm font-bold text-primary">Conversión activa</p>
                                <p class="text-xs text-secondary">Optimizada para ventas</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <section class="mx-auto max-w-[1200px] px-6 py-20">
        <div class="flex flex-col md:flex-row md:items-end justify-between gap-6 mb-10">
            <div class="max-w-xl">
                <p class="text-tertiary font-bold tracking-wider text-xs uppercase mb-2">Descubre la colección</p>
                <h2 class="text-4xl font-extrabold text-primary tracking-tight">Selección Destacada</h2>
            </div>
            <button class="group flex items-center gap-2 h-11 px-6 rounded-xl bg-white border border-secondary/20 hover:border-primary text-sm font-semibold text-primary transition-all shadow-xs hover:shadow-md">
                Ver todo el catálogo
                <svg class="w-4 h-4 transform group-hover:translate-x-1 transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 8l4 4m0 0l-4 4m4-4H3"></path></svg>
            </button>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-x-6 gap-y-10">
            <?php foreach ($products as $item): ?>
                <article class="group relative flex flex-col bg-transparent">
                    <div class="relative w-full aspect-[4/5] rounded-2xl overflow-hidden bg-secondary/5 mb-4">
                        <img src="<?php echo s((string) ($item['img'] ?? '')); ?>" alt="<?php echo s((string) ($item['name'] ?? '')); ?>" class="absolute inset-0 w-full h-full object-cover transform group-hover:scale-105 transition-transform duration-700 ease-out">
                        
                        <div class="absolute top-3 left-3">
                            <span class="inline-flex items-center px-2.5 py-1 rounded-lg bg-white/90 backdrop-blur-xs text-xs font-bold text-primary shadow-xs"><?php echo s((string) ($item['tag'] ?? '')); ?></span>
                        </div>
                        
                        <div class="absolute inset-x-4 bottom-4 translate-y-4 opacity-0 group-hover:translate-y-0 group-hover:opacity-100 transition-all duration-300">
                            <button class="w-full h-11 rounded-xl bg-white/95 backdrop-blur-md text-primary font-bold text-sm shadow-xl flex items-center justify-center gap-2 hover:bg-primary hover:text-white transition-colors">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z"></path></svg>
                                Añadir al carro
                            </button>
                        </div>
                    </div>
                    <div class="flex-1 flex flex-col">
                        <div class="flex items-start justify-between gap-2 mb-1">
                            <h3 class="font-bold text-primary text-lg leading-tight group-hover:text-tertiary transition-colors"><?php echo s((string) ($item['name'] ?? '')); ?></h3>
                            <span class="text-base font-extrabold text-primary whitespace-nowrap"><?php echo s((string) ($item['price'] ?? '')); ?></span>
                        </div>
                        <p class="text-sm text-secondary line-clamp-2 mt-1"><?php echo s((string) ($item['desc'] ?? '')); ?></p>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="mx-auto max-w-[1200px] px-6 py-12 pb-24 grid grid-cols-1 lg:grid-cols-5 gap-6">
        <div class="lg:col-span-3 relative rounded-[2rem] overflow-hidden bg-primary text-white p-10 md:p-12 flex flex-col justify-center">
            <div class="absolute inset-0 opacity-10" style="background-image: radial-gradient(circle at 2px 2px, white 1px, transparent 0); background-size: 24px 24px;"></div>
            <div class="absolute top-0 right-0 -translate-y-1/2 translate-x-1/3 w-96 h-96 bg-tertiary rounded-full blur-3xl opacity-50 pointer-events-none"></div>
            
            <div class="relative z-10 max-w-lg">
                <span class="inline-flex items-center px-3 py-1 rounded-full bg-white/10 border border-white/20 text-xs font-bold tracking-widest uppercase mb-4 text-white">Promoción Especial</span>
                <h3 class="text-3xl md:text-4xl font-extrabold mb-4 leading-tight"><?php echo s((string) ($promo['title'] ?? '')); ?></h3>
                <p class="text-white/80 text-lg mb-8"><?php echo s((string) ($promo['text'] ?? '')); ?></p>
                <div class="flex flex-wrap gap-4">
                    <button class="h-12 px-6 rounded-xl bg-white text-primary font-bold shadow-lg hover:shadow-xl hover:-translate-y-0.5 transition-all"><?php echo s((string) ($promo['cta_primary'] ?? '')); ?></button>
                    <button class="h-12 px-6 rounded-xl bg-white/10 hover:bg-white/20 border border-white/20 text-white font-bold transition-all"><?php echo s((string) ($promo['cta_secondary'] ?? '')); ?></button>
                </div>
            </div>
        </div>

        <div class="lg:col-span-2 flex flex-col gap-6">
            <?php foreach (array_slice($testimonials, 0, 2) as $idx => $it): ?>
                <div class="flex-1 rounded-[2rem] bg-white border border-secondary/10 p-8 shadow-xs flex flex-col justify-center relative overflow-hidden group hover:shadow-md transition-shadow">
                    <div class="absolute top-8 right-8 text-secondary/10 group-hover:text-tertiary/10 transition-colors">
                        <svg class="w-12 h-12" fill="currentColor" viewBox="0 0 24 24"><path d="M14.017 21v-7.391c0-5.704 3.731-9.57 8.983-10.609l.995 2.151c-2.432.917-3.995 3.638-3.995 5.849h4v10h-9.983zm-14.017 0v-7.391c0-5.704 3.748-9.57 9-10.609l.996 2.151c-2.433.917-3.996 3.638-3.996 5.849h3.983v10h-9.983z" /></svg>
                    </div>
                    <blockquote class="relative z-10 text-primary font-medium text-lg leading-relaxed mb-6">"<?php echo s((string) ($it['quote'] ?? '')); ?>"</blockquote>
                    <div class="relative z-10 flex items-center gap-3 mt-auto">
                        <div class="w-10 h-10 rounded-full bg-secondary/10 flex items-center justify-center text-primary font-bold text-sm">
                            <?php echo substr(s((string) ($it['author'] ?? 'A')), 0, 1); ?>
                        </div>
                        <p class="font-bold text-primary text-sm"><?php echo s((string) ($it['author'] ?? '')); ?></p>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </section>

    <footer class="bg-white border-t border-secondary/10 pb-10 pt-16">
        <div class="mx-auto max-w-[1200px] px-6">
            <div class="flex flex-col md:flex-row justify-between items-center gap-6 mb-12">
                <div class="flex items-center gap-3">
                    <div class="h-12 w-12 rounded-xl bg-gradient-to-br from-primary to-primary/80 text-white flex items-center justify-center text-lg font-bold shadow-lg">SB</div>
                    <div>
                        <p class="font-extrabold text-xl text-primary"><?php echo s((string) ($footer['brand'] ?? 'Store Builder')); ?></p>
                        <p class="text-sm text-secondary font-medium"><?php echo s((string) ($footer['text'] ?? '')); ?></p>
                    </div>
                </div>
                <div class="flex gap-2">
                    <a href="#" class="w-10 h-10 rounded-full bg-secondary/5 hover:bg-primary hover:text-white flex items-center justify-center text-secondary transition-colors"><svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24"><path d="M24 4.557c-.883.392-1.832.656-2.828.775 1.017-.609 1.798-1.574 2.165-2.724-.951.564-2.005.974-3.127 1.195-.897-.957-2.178-1.555-3.594-1.555-3.179 0-5.515 2.966-4.797 6.045-4.091-.205-7.719-2.165-10.148-5.144-1.29 2.213-.669 5.108 1.523 6.574-.806-.026-1.566-.247-2.229-.616-.054 2.281 1.581 4.415 3.949 4.89-.693.188-1.452.232-2.224.084.626 1.956 2.444 3.379 4.6 3.419-2.07 1.623-4.678 2.348-7.29 2.04 2.179 1.397 4.768 2.212 7.548 2.212 9.142 0 14.307-7.721 13.995-14.646.962-.695 1.797-1.562 2.457-2.549z"/></svg></a>
                    <a href="#" class="w-10 h-10 rounded-full bg-secondary/5 hover:bg-primary hover:text-white flex items-center justify-center text-secondary transition-colors"><svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24"><path d="M12 2.163c3.204 0 3.584.012 4.85.07 3.252.148 4.771 1.691 4.919 4.919.058 1.265.069 1.645.069 4.849 0 3.205-.012 3.584-.069 4.849-.149 3.225-1.664 4.771-4.919 4.919-1.266.058-1.644.07-4.85.07-3.204 0-3.584-.012-4.849-.07-3.26-.149-4.771-1.699-4.919-4.92-.058-1.265-.07-1.644-.07-4.849 0-3.204.013-3.583.07-4.849.149-3.227 1.664-4.771 4.919-4.919 1.266-.057 1.645-.069 4.849-.069zm0-2.163c-3.259 0-3.667.014-4.947.072-4.358.2-6.78 2.618-6.98 6.98-.059 1.281-.073 1.689-.073 4.948 0 3.259.014 3.668.072 4.948.2 4.358 2.618 6.78 6.98 6.98 1.281.058 1.689.072 4.948.072 3.259 0 3.668-.014 4.948-.072 4.354-.2 6.782-2.618 6.979-6.98.059-1.28.073-1.689.073-4.948 0-3.259-.014-3.667-.072-4.947-.196-4.354-2.617-6.78-6.979-6.98-1.281-.059-1.69-.073-4.949-.073zm0 5.838c-3.403 0-6.162 2.759-6.162 6.162s2.759 6.163 6.162 6.163 6.162-2.759 6.162-6.163c0-3.403-2.759-6.162-6.162-6.162zm0 10.162c-2.209 0-4-1.79-4-4 0-2.209 1.791-4 4-4s4 1.791 4 4c0 2.21-1.791 4-4 4zm6.406-11.845c-.796 0-1.441.645-1.441 1.44s.645 1.44 1.441 1.44c.795 0 1.439-.645 1.439-1.44s-.644-1.44-1.439-1.44z"/></svg></a>
                </div>
            </div>
            <div class="border-t border-secondary/10 pt-8 flex flex-col sm:flex-row items-center justify-between gap-4">
                <p class="text-sm text-secondary">© <?php echo date('Y'); ?> <?php echo s((string) ($footer['brand'] ?? 'Store Builder')); ?>. Todos los derechos reservados.</p>
                <div class="flex flex-wrap items-center gap-6">
                    <a href="#" class="text-sm text-secondary hover:text-primary font-medium transition-colors">Privacidad</a>
                    <a href="#" class="text-sm text-secondary hover:text-primary font-medium transition-colors">Términos</a>
                    <a href="#" class="text-sm text-secondary hover:text-primary font-medium transition-colors">Soporte</a>
                </div>
            </div>
        </div>
    </footer>
</div>

<script>
(function(){
    const safeToast = (msg, type) => {
        if (typeof window.crmToast === 'function') {
            window.crmToast(msg, type);
        } else if (typeof window.showToast === 'function') {
            window.showToast(msg, type);
        }
    };

    const reloadCurrentView = () => {
        try {
            if (typeof window.crmReloadMainContent === 'function') {
                window.crmReloadMainContent('router.php?view=store_builder_landing', 'admin.php?view=store_builder_landing');
                return;
            }
            if (window.htmx && typeof window.htmx.ajax === 'function') {
                const maybePromise = window.htmx.ajax('GET', 'router.php?view=store_builder_landing', { target: '#main-content', swap: 'innerHTML' });
                if (maybePromise && typeof maybePromise.catch === 'function') {
                    maybePromise.catch(() => {});
                }
                return;
            }
        } catch (e) {}
    };

    const state = {
        metrics: <?php echo json_encode(array_values($metrics), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>,
        products: <?php echo json_encode(array_values($products), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>,
        testimonials: <?php echo json_encode(array_values($testimonials), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>
    };

    const ensureArray = (key) => {
        if (!Array.isArray(state[key])) state[key] = [];
    };

    const rowBtn = (label, fn) => {
        const b = document.createElement('button');
        b.type = 'button';
        b.className = 'h-8 px-2 rounded-md border border-secondary/20 text-[11px]';
        b.textContent = label;
        b.addEventListener('click', fn);
        return b;
    };

    const input = (value, ph) => {
        const i = document.createElement('input');
        i.type = 'text';
        i.value = value || '';
        i.placeholder = ph;
        i.className = 'h-9 px-2 rounded-md border border-secondary/20 text-xs';
        return i;
    };

    const renderMetrics = () => {
        ensureArray('metrics');
        const wrap = document.getElementById('sb-metrics-list');
        if (!wrap) return;
        wrap.innerHTML = '';
        state.metrics.forEach((row, idx) => {
            const line = document.createElement('div');
            line.className = 'grid grid-cols-[1fr_1fr_auto] gap-2 items-center';
            const a = input(row.value || '', 'Valor');
            const b = input(row.label || '', 'Etiqueta');
            a.oninput = () => { state.metrics[idx].value = a.value; };
            b.oninput = () => { state.metrics[idx].label = b.value; };
            const tools = document.createElement('div');
            tools.className = 'flex gap-1';
            tools.appendChild(rowBtn('↑', () => sbMoveRow('metrics', idx, -1)));
            tools.appendChild(rowBtn('↓', () => sbMoveRow('metrics', idx, 1)));
            tools.appendChild(rowBtn('⎘', () => sbDuplicateRow('metrics', idx)));
            tools.appendChild(rowBtn('✕', () => sbRemoveRow('metrics', idx)));
            line.appendChild(a); line.appendChild(b); line.appendChild(tools);
            wrap.appendChild(line);
        });
    };

    const renderProducts = () => {
        ensureArray('products');
        const wrap = document.getElementById('sb-products-list');
        if (!wrap) return;
        wrap.innerHTML = '';
        state.products.forEach((row, idx) => {
            const card = document.createElement('div');
            card.className = 'rounded-md border border-secondary/15 p-2 space-y-2';
            const r1 = document.createElement('div');
            r1.className = 'grid grid-cols-1 md:grid-cols-3 gap-2';
            const name = input(row.name || '', 'Nombre');
            const price = input(row.price || '', 'Precio');
            const tag = input(row.tag || '', 'Tag');
            [name, price, tag].forEach((el, i) => el.oninput = () => { if(i===0)state.products[idx].name=el.value; if(i===1)state.products[idx].price=el.value; if(i===2)state.products[idx].tag=el.value; });
            r1.append(name, price, tag);
            const r2 = document.createElement('div');
            r2.className = 'grid grid-cols-1 md:grid-cols-2 gap-2';
            const desc = input(row.desc || '', 'Descripción');
            const img = input(row.img || '', 'URL imagen');
            desc.oninput = () => { state.products[idx].desc = desc.value; };
            img.oninput = () => { state.products[idx].img = img.value; };
            r2.append(desc, img);
            const tools = document.createElement('div');
            tools.className = 'flex gap-1';
            tools.appendChild(rowBtn('↑', () => sbMoveRow('products', idx, -1)));
            tools.appendChild(rowBtn('↓', () => sbMoveRow('products', idx, 1)));
            tools.appendChild(rowBtn('Duplicar', () => sbDuplicateRow('products', idx)));
            tools.appendChild(rowBtn('Eliminar', () => sbRemoveRow('products', idx)));
            card.append(r1, r2, tools);
            wrap.appendChild(card);
        });
    };

    const renderTestimonials = () => {
        ensureArray('testimonials');
        const wrap = document.getElementById('sb-testimonials-list');
        if (!wrap) return;
        wrap.innerHTML = '';
        state.testimonials.forEach((row, idx) => {
            const card = document.createElement('div');
            card.className = 'grid grid-cols-[1fr_1fr_auto] gap-2 items-center';
            const q = input(row.quote || '', 'Cita');
            const a = input(row.author || '', 'Autor');
            q.oninput = () => { state.testimonials[idx].quote = q.value; };
            a.oninput = () => { state.testimonials[idx].author = a.value; };
            const tools = document.createElement('div');
            tools.className = 'flex gap-1';
            tools.appendChild(rowBtn('↑', () => sbMoveRow('testimonials', idx, -1)));
            tools.appendChild(rowBtn('↓', () => sbMoveRow('testimonials', idx, 1)));
            tools.appendChild(rowBtn('⎘', () => sbDuplicateRow('testimonials', idx)));
            tools.appendChild(rowBtn('✕', () => sbRemoveRow('testimonials', idx)));
            card.append(q, a, tools);
            wrap.appendChild(card);
        });
    };

    window.sbRemoveRow = function(key, idx){
        ensureArray(key);
        state[key].splice(idx, 1);
        sbRender(key);
    };

    window.sbDuplicateRow = function(key, idx){
        ensureArray(key);
        const row = state[key][idx] || {};
        state[key].splice(idx + 1, 0, JSON.parse(JSON.stringify(row)));
        sbRender(key);
    };

    window.sbMoveRow = function(key, idx, dir){
        ensureArray(key);
        const j = idx + dir;
        if (j < 0 || j >= state[key].length) return;
        const tmp = state[key][idx];
        state[key][idx] = state[key][j];
        state[key][j] = tmp;
        sbRender(key);
    };

    window.sbAddRow = function(key){
        ensureArray(key);
        if (key === 'metrics') state.metrics.push({ value: '', label: '' });
        if (key === 'products') state.products.push({ name: '', price: '', tag: '', desc: '', img: '' });
        if (key === 'testimonials') state.testimonials.push({ quote: '', author: '' });
        sbRender(key);
    };

    window.sbRender = function(key){
        if (key === 'metrics') renderMetrics();
        if (key === 'products') renderProducts();
        if (key === 'testimonials') renderTestimonials();
    };

    const postJson = async (url, payload) => {
        const fd = new FormData();
        Object.keys(payload).forEach((k) => fd.append(k, payload[k]));
        const rsp = await fetch(url, { method: 'POST', credentials: 'same-origin', body: fd });
        const data = await rsp.json().catch(() => ({ ok: false, error: 'Respuesta inválida' }));
        if (!data.ok) throw new Error(data.error || 'Error');
        return data;
    };

    window.sbSaveSection = async function(ev, key){
        ev.preventDefault();
        try {
            let payload = {};
            if (key === 'hero') {
                payload = {
                    eyebrow: <?php echo json_encode((string) ($hero['eyebrow'] ?? ''), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>,
                    title: document.getElementById('sb-hero-title').value.trim(),
                    subtitle: document.getElementById('sb-hero-subtitle').value.trim(),
                    cta_primary: <?php echo json_encode((string) ($hero['cta_primary'] ?? 'Empezar demo'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>,
                    cta_secondary: <?php echo json_encode((string) ($hero['cta_secondary'] ?? 'Ver estructura'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>,
                    hero_image: <?php echo json_encode((string) ($hero['hero_image'] ?? ''), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>
                };
            } else if (key === 'promo') {
                payload = {
                    title: document.getElementById('sb-promo-title').value.trim(),
                    text: document.getElementById('sb-promo-text').value.trim(),
                    cta_primary: <?php echo json_encode((string) ($promo['cta_primary'] ?? 'Crear campaña'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>,
                    cta_secondary: <?php echo json_encode((string) ($promo['cta_secondary'] ?? 'Duplicar sección'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>
                };
            } else if (key === 'footer') {
                payload = {
                    brand: document.getElementById('sb-footer-brand').value.trim(),
                    text: document.getElementById('sb-footer-text').value.trim()
                };
            } else if (key === 'metrics' || key === 'products' || key === 'testimonials') {
                payload = Array.isArray(state[key]) ? state[key] : [];
            }
            await postJson('router.php?view=store_builder_landing&action=save_section', {
                section_key: key,
                content_json: JSON.stringify(payload)
            });
            safeToast('Sección guardada', 'success');
            reloadCurrentView();
        } catch (e) {
            safeToast(e.message || 'Error al guardar', 'error');
        }
        return false;
    };

    window.sbResetDemo = async function(ev){
        ev.preventDefault();
        try {
            await postJson('router.php?view=store_builder_landing&action=reset_demo', {});
            safeToast('Demo restaurada', 'success');
            reloadCurrentView();
        } catch (e) {
            safeToast(e.message || 'Error al restaurar', 'error');
        }
        return false;
    };

    window.sbResetSection = async function(key){
        try {
            await postJson('router.php?view=store_builder_landing&action=reset_section', { section_key: key });
            safeToast('Sección restaurada', 'success');
            reloadCurrentView();
        } catch (e) {
            safeToast(e.message || 'Error al restaurar sección', 'error');
        }
    };

    sbRender('metrics');
    sbRender('products');
    sbRender('testimonials');
})();
</script>
