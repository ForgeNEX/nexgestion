<?php
require_once dirname(__DIR__) . '/lib/schema.php';
store_builder_ensure_schema($pdo);
$canManageCatalog = isset($gestor_modulos)
    && is_object($gestor_modulos)
    && method_exists($gestor_modulos, 'tienePermiso')
    && $gestor_modulos->tienePermiso('store_builder', 'store_builder_catalog.gestionar', $current_group_id ?? null);
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Catálogo y configuración';
    $moduleHeroDescription = 'Gestión operativa de Store Builder · Catálogo.';
    $moduleHeroActionsHtml = '<a href="admin.php?view=store_builder_orders" hx-get="router.php?view=store_builder_orders" hx-target="#main-content" hx-push-url="admin.php?view=store_builder_orders" class="' . s(ui_button_classes('secondary', 'md')) . ' inline-flex items-center">Pedidos</a>'
        . '<a href="admin.php?view=store_builder_design" hx-get="router.php?view=store_builder_design" hx-target="#main-content" hx-push-url="admin.php?view=store_builder_design" class="' . s(ui_button_classes('primary', 'md')) . ' inline-flex items-center">Diseño</a>';
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>

<div class="p-4 md:p-6 space-y-4" x-data="storeBuilderCatalog()" x-init="init()">
    <div role="group" aria-label="Sección del catálogo" class="bg-white border border-secondary/15 rounded-[22px] p-2 inline-flex gap-2">
        <button type="button" @click="tab='products'" <?php echo s(ui_selected_attribute(true, 'pressed')); ?> :aria-pressed="tab==='products'" class="<?php echo s(ui_selectable_classes('segment')); ?> h-10 px-4 rounded-xl text-sm border">Productos</button>
        <button type="button" @click="tab='categories'" <?php echo s(ui_selected_attribute(false, 'pressed')); ?> :aria-pressed="tab==='categories'" class="<?php echo s(ui_selectable_classes('segment')); ?> h-10 px-4 rounded-xl text-sm border">Categorías</button>
        <button type="button" @click="tab='settings'" <?php echo s(ui_selected_attribute(false, 'pressed')); ?> :aria-pressed="tab==='settings'" class="<?php echo s(ui_selectable_classes('segment')); ?> h-10 px-4 rounded-xl text-sm border">Ajustes</button>
    </div>

    <template x-if="error">
        <article role="alert" data-ds-tone="danger" class="rounded-[20px] border border-secondary/15 bg-white px-4 py-3 text-sm" x-text="error"></article>
    </template>

    <section x-show="tab==='products'" x-cloak class="space-y-4">
        <div class="grid grid-cols-2 xl:grid-cols-4 gap-3">
            <article class="rounded-[20px] border border-secondary/15 bg-white px-4 py-3">
                <p class="label-mono text-[10px] text-secondary">TOTAL</p>
                <p class="text-2xl font-bold text-primary mt-1" x-text="productStats.total"></p>
            </article>
            <article class="rounded-[20px] border border-secondary/15 bg-white px-4 py-3">
                <p class="label-mono text-[10px] text-secondary">ACTIVOS</p>
                <p class="text-2xl font-bold text-primary mt-1" x-text="productStats.active"></p>
            </article>
            <article class="rounded-[20px] border border-secondary/15 bg-white px-4 py-3">
                <p class="label-mono text-[10px] text-secondary">DESTACADOS</p>
                <p class="text-2xl font-bold text-primary mt-1" x-text="productStats.featured"></p>
            </article>
            <article class="rounded-[20px] border border-secondary/15 bg-white px-4 py-3">
                <p class="label-mono text-[10px] text-secondary">VISIBLES</p>
                <p class="text-2xl font-bold text-primary mt-1" x-text="filteredProducts.length"></p>
            </article>
        </div>

        <section class="bg-white border border-secondary/15 rounded-[24px] p-4 lg:p-5 shadow-xs space-y-4">
            <div class="flex flex-col lg:flex-row lg:items-end lg:justify-between gap-3">
                <div>
                    <p class="label-mono text-[10px] text-secondary mb-1">PRODUCTOS</p>
                    <p class="text-sm text-secondary">Gestión comercial con búsqueda, filtros y acceso rápido a edición.</p>
                </div>
                <div class="flex items-center gap-2">
                    <button type="button" @click="clearProductFilters()" class="<?php echo s(ui_button_classes('secondary', 'md')); ?>" x-show="hasActiveProductFilters()" x-cloak>Limpiar</button>
                    <?php if ($canManageCatalog): ?><button type="button" @click="openProductCreate()" class="<?php echo s(ui_button_classes('primary', 'md')); ?>">Nuevo producto</button><?php endif; ?>
                    <button type="button" @click="loadProducts()" class="<?php echo s(ui_button_classes('secondary', 'md')); ?>" :disabled="loadingProducts">
                        <span x-text="loadingProducts ? 'Actualizando...' : 'Refrescar'"></span>
                    </button>
                </div>
            </div>

            <div class="grid grid-cols-1 xl:grid-cols-[minmax(0,1.2fr)_220px_220px_220px] gap-3">
                <label class="grid gap-2">
                    <span class="label-mono text-[10px] text-secondary">BUSCAR</span>
                    <input x-model="productFilters.query" type="search" placeholder="Nombre, slug, SKU o categoría..." class="<?php echo s(ui_field_classes('text')); ?>">
                </label>
                <label class="grid gap-2">
                    <span class="label-mono text-[10px] text-secondary">ESTADO</span>
                    <select x-model="productFilters.status" data-core-select data-core-select-engine="native" class="<?php echo s(ui_field_classes('select')); ?>">
                        <option value="">Todos</option>
                        <option value="active">Activo</option>
                        <option value="draft">Borrador</option>
                        <option value="archived">Archivado</option>
                    </select>
                </label>
                <label class="grid gap-2">
                    <span class="label-mono text-[10px] text-secondary">SELECCIÓN</span>
                    <select x-model="productFilters.featured" data-core-select data-core-select-engine="native" class="<?php echo s(ui_field_classes('select')); ?>">
                        <option value="">Todos</option>
                        <option value="featured">Destacados</option>
                        <option value="normal">No destacados</option>
                    </select>
                </label>
                <label class="grid gap-2">
                    <span class="label-mono text-[10px] text-secondary">ORDENAR</span>
                    <select x-model="productFilters.sort" data-core-select data-core-select-engine="native" class="<?php echo s(ui_field_classes('select')); ?>">
                        <option value="sort_order">Orden manual</option>
                        <option value="name_asc">Nombre A-Z</option>
                        <option value="price_desc">Precio mayor</option>
                        <option value="price_asc">Precio menor</option>
                        <option value="recent">Más recientes</option>
                    </select>
                </label>
            </div>

            <div class="space-y-3" x-show="!loadingProducts" x-cloak>
                <template x-if="!filteredProducts.length">
                    <article class="rounded-[20px] border border-dashed border-secondary/25 bg-[#f8fafc] px-5 py-8 text-center text-sm text-secondary">
                        No hay productos que coincidan con los filtros actuales.
                    </article>
                </template>

                <div class="grid grid-cols-1 2xl:grid-cols-2 gap-3">
                    <template x-for="product in filteredProducts" :key="product.id">
                        <article class="rounded-[22px] border border-secondary/15 bg-white shadow-xs overflow-hidden">
                            <div class="grid grid-cols-[120px_minmax(0,1fr)] gap-0">
                                <div class="bg-[#f8fafc] border-r border-secondary/10">
                                    <img :src="product.image_url || fallbackImage(product.sku || product.name || 'Producto')" :alt="product.name || 'Producto'" class="w-full h-full min-h-[140px] object-cover">
                                </div>
                                <div class="p-4 space-y-3">
                                    <div class="flex flex-wrap items-start justify-between gap-3">
                                        <div class="space-y-1 min-w-0">
                                            <div class="flex flex-wrap items-center gap-2">
                                                <h3 class="text-base font-bold text-primary truncate" x-text="product.name || 'Producto sin nombre'"></h3>
                                                <span class="<?php echo s(ui_badge_classes('neutral', 'soft', 'sm')); ?>" :class="product.status==='active' ? '<?php echo s(ui_badge_skin_classes('success', 'soft')); ?>' : (product.status==='draft' ? '<?php echo s(ui_badge_skin_classes('warning', 'soft')); ?>' : '<?php echo s(ui_badge_skin_classes('neutral', 'soft')); ?>')" x-text="prettyStatus(product.status)"></span>
                                                <span class="<?php echo s(ui_badge_classes('warning', 'soft', 'sm')); ?>" x-show="Number(product.is_featured||0)===1" x-cloak>Destacado</span>
                                            </div>
                                            <p class="text-sm text-secondary" x-text="product.slug || '-'"></p>
                                            <p class="text-xs text-secondary">
                                                <span x-text="product.sku || 'Sin SKU'"></span>
                                                <span> · </span>
                                                <span x-text="formatMoney(product.price)"></span>
                                            </p>
                                        </div>
                                        <div class="flex items-center gap-2">
                                            <?php if ($canManageCatalog): ?><button type="button" @click="openProductEdit(product)" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>">Editar</button>
                                            <button type="button" @click="deleteProduct(product)" class="<?php echo s(ui_button_classes('danger', 'sm')); ?>">Eliminar</button><?php endif; ?>
                                        </div>
                                    </div>

                                    <p class="text-sm text-secondary leading-6" x-text="product.short_description || 'Sin descripción corta.'"></p>

                                    <div class="flex flex-wrap gap-2">
                                        <template x-for="cat in (product.categories || [])" :key="cat.id">
                                            <span class="<?php echo s(ui_badge_classes('neutral', 'soft', 'sm')); ?>" x-text="cat.name"></span>
                                        </template>
                                        <span x-show="!(product.categories || []).length" x-cloak class="<?php echo s(ui_badge_classes('neutral', 'soft', 'sm')); ?>">Sin categorías</span>
                                    </div>
                                </div>
                            </div>
                        </article>
                    </template>
                </div>
            </div>
        </section>
    </section>

    <section x-show="tab==='categories'" x-cloak class="space-y-4">
        <div class="grid grid-cols-2 xl:grid-cols-4 gap-3">
            <article class="rounded-[20px] border border-secondary/15 bg-white px-4 py-3">
                <p class="label-mono text-[10px] text-secondary">TOTAL</p>
                <p class="text-2xl font-bold text-primary mt-1" x-text="categoryStats.total"></p>
            </article>
            <article class="rounded-[20px] border border-secondary/15 bg-white px-4 py-3">
                <p class="label-mono text-[10px] text-secondary">ACTIVAS</p>
                <p class="text-2xl font-bold text-primary mt-1" x-text="categoryStats.active"></p>
            </article>
            <article class="rounded-[20px] border border-secondary/15 bg-white px-4 py-3">
                <p class="label-mono text-[10px] text-secondary">PORTADA</p>
                <p class="text-2xl font-bold text-primary mt-1" x-text="categoryStats.featured"></p>
            </article>
            <article class="rounded-[20px] border border-secondary/15 bg-white px-4 py-3">
                <p class="label-mono text-[10px] text-secondary">VISIBLES</p>
                <p class="text-2xl font-bold text-primary mt-1" x-text="filteredCategories.length"></p>
            </article>
        </div>

        <section class="bg-white border border-secondary/15 rounded-[24px] p-4 lg:p-5 shadow-xs space-y-4">
            <div class="flex flex-col lg:flex-row lg:items-end lg:justify-between gap-3">
                <div>
                    <p class="label-mono text-[10px] text-secondary mb-1">CATEGORÍAS</p>
                    <p class="text-sm text-secondary">Estructura de navegación comercial con jerarquía, portada y SEO básico.</p>
                </div>
                <div class="flex items-center gap-2">
                    <button type="button" @click="clearCategoryFilters()" class="<?php echo s(ui_button_classes('secondary', 'md')); ?>" x-show="hasActiveCategoryFilters()" x-cloak>Limpiar</button>
                    <?php if ($canManageCatalog): ?><button type="button" @click="openCategoryCreate()" class="<?php echo s(ui_button_classes('primary', 'md')); ?>">Nueva categoría</button><?php endif; ?>
                    <button type="button" @click="loadCategories()" class="<?php echo s(ui_button_classes('secondary', 'md')); ?>" :disabled="loadingCategories">
                        <span x-text="loadingCategories ? 'Actualizando...' : 'Refrescar'"></span>
                    </button>
                </div>
            </div>

            <div class="grid grid-cols-1 xl:grid-cols-[minmax(0,1.2fr)_220px_220px] gap-3">
                <label class="grid gap-2">
                    <span class="label-mono text-[10px] text-secondary">BUSCAR</span>
                    <input x-model="categoryFilters.query" type="search" placeholder="Nombre, slug o descripción..." class="<?php echo s(ui_field_classes('text')); ?>">
                </label>
                <label class="grid gap-2">
                    <span class="label-mono text-[10px] text-secondary">ESTADO</span>
                    <select x-model="categoryFilters.status" data-core-select data-core-select-engine="native" class="<?php echo s(ui_field_classes('select')); ?>">
                        <option value="">Todas</option>
                        <option value="active">Activa</option>
                        <option value="draft">Borrador</option>
                        <option value="archived">Archivada</option>
                    </select>
                </label>
                <label class="grid gap-2">
                    <span class="label-mono text-[10px] text-secondary">SELECCIÓN</span>
                    <select x-model="categoryFilters.featured" data-core-select data-core-select-engine="native" class="<?php echo s(ui_field_classes('select')); ?>">
                        <option value="">Todas</option>
                        <option value="featured">Portada</option>
                        <option value="normal">No portada</option>
                    </select>
                </label>
            </div>

            <div class="space-y-3" x-show="!loadingCategories" x-cloak>
                <template x-if="!filteredCategories.length">
                    <article class="rounded-[20px] border border-dashed border-secondary/25 bg-[#f8fafc] px-5 py-8 text-center text-sm text-secondary">
                        No hay categorías que coincidan con los filtros actuales.
                    </article>
                </template>

                <template x-for="category in filteredCategories" :key="category.id">
                    <article class="rounded-[22px] border border-secondary/15 bg-white shadow-xs overflow-hidden" :style="categoryDepthStyle(category)">
                        <div class="grid grid-cols-[120px_minmax(0,1fr)] gap-0">
                            <div class="bg-[#f8fafc] border-r border-secondary/10">
                                <img :src="category.image_url || fallbackImage(category.name || category.slug || 'Categoria')" :alt="category.name || 'Categoría'" class="w-full h-full min-h-[140px] object-cover">
                            </div>
                            <div class="p-4 space-y-3">
                                <div class="flex flex-wrap items-start justify-between gap-3">
                                    <div class="space-y-1 min-w-0">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <h3 class="text-base font-bold text-primary truncate" x-text="category.name || 'Categoría sin nombre'"></h3>
                                            <span class="<?php echo s(ui_badge_classes('neutral', 'soft', 'sm')); ?>" :class="category.status==='active' ? '<?php echo s(ui_badge_skin_classes('success', 'soft')); ?>' : (category.status==='draft' ? '<?php echo s(ui_badge_skin_classes('warning', 'soft')); ?>' : '<?php echo s(ui_badge_skin_classes('neutral', 'soft')); ?>')" x-text="prettyStatus(category.status)"></span>
                                            <span class="<?php echo s(ui_badge_classes('warning', 'soft', 'sm')); ?>" x-show="Number(category.is_featured||0)===1" x-cloak>Portada</span>
                                        </div>
                                        <p class="text-sm text-secondary" x-text="category.slug || '-'"></p>
                                        <p class="text-xs text-secondary">
                                            <span x-text="'Orden ' + (category.sort_order || 0)"></span>
                                            <span x-show="category.parent_name"> · </span>
                                            <span x-show="category.parent_name" x-text="'Padre: ' + category.parent_name"></span>
                                        </p>
                                    </div>
                                    <div class="flex items-center gap-2">
                                        <?php if ($canManageCatalog): ?><button type="button" @click="openCategoryEdit(category)" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>">Editar</button>
                                        <button type="button" @click="deleteCategory(category)" class="<?php echo s(ui_button_classes('danger', 'sm')); ?>">Eliminar</button><?php endif; ?>
                                    </div>
                                </div>

                                <p class="text-sm text-secondary leading-6" x-text="category.description || 'Sin descripción.'"></p>
                            </div>
                        </div>
                    </article>
                </template>
            </div>
        </section>
    </section>

    <section x-show="tab==='settings'" x-cloak class="bg-white border border-secondary/15 rounded-[24px] p-4 lg:p-5 shadow-xs space-y-4">
        <div class="flex items-center justify-between gap-3">
            <div>
                <p class="label-mono text-[10px] text-secondary mb-1">AJUSTES STORE</p>
                <p class="text-sm text-secondary">Identidad, hero, SEO, envío y curación de portada desde la misma consola del módulo.</p>
            </div>
            <?php if ($canManageCatalog): ?><button type="button" @click="saveSettings()" class="<?php echo s(ui_button_classes('primary', 'md')); ?>" :disabled="savingSettings">
                <span x-text="savingSettings ? 'Guardando...' : 'Guardar ajustes'"></span>
            </button><?php endif; ?>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-3">
            <label class="grid gap-2">
                <span class="label-mono text-[10px] text-secondary">NOMBRE TIENDA</span>
                <input x-model="settings.store_name" class="<?php echo s(ui_field_classes('text')); ?>" :disabled="!canManage">
            </label>
            <label class="grid gap-2">
                <span class="label-mono text-[10px] text-secondary">CLAIM CORTO</span>
                <input x-model="settings.store_tagline" class="<?php echo s(ui_field_classes('text')); ?>" :disabled="!canManage">
            </label>
            <label class="grid gap-2">
                <span class="label-mono text-[10px] text-secondary">HERO TÍTULO</span>
                <input x-model="settings.hero_title" class="<?php echo s(ui_field_classes('text')); ?>" :disabled="!canManage">
            </label>
            <label class="grid gap-2">
                <span class="label-mono text-[10px] text-secondary">HERO CTA ENLACE</span>
                <input x-model="settings.hero_cta_link" class="<?php echo s(ui_field_classes('text')); ?>" :disabled="!canManage" placeholder="router.php?public_alias=tienda">
            </label>
            <label class="grid gap-2">
                <span class="label-mono text-[10px] text-secondary">HERO CTA TEXTO</span>
                <input x-model="settings.hero_cta_label" class="<?php echo s(ui_field_classes('text')); ?>" :disabled="!canManage">
            </label>
            <label class="grid gap-2">
                <span class="label-mono text-[10px] text-secondary">SEO TITLE</span>
                <input x-model="settings.seo_title" class="<?php echo s(ui_field_classes('text')); ?>" :disabled="!canManage">
            </label>
            <label class="grid gap-2 lg:col-span-2">
                <span class="label-mono text-[10px] text-secondary">HERO TEXTO</span>
                <textarea x-model="settings.hero_text" class="<?php echo s(ui_field_classes('textarea')); ?>" :disabled="!canManage"></textarea>
            </label>
            <label class="grid gap-2 lg:col-span-2">
                <span class="label-mono text-[10px] text-secondary">SEO DESCRIPTION</span>
                <textarea x-model="settings.seo_description" class="<?php echo s(ui_field_classes('textarea')); ?>" :disabled="!canManage"></textarea>
            </label>
        </div>

        <section class="rounded-[22px] border border-secondary/15 bg-[#f8fafc] p-4 space-y-4">
            <div>
                <p class="label-mono text-[10px] text-secondary mb-1">CHECKOUT · ENVÍO MVP</p>
                <p class="text-sm text-secondary">Define una lógica inicial simple para el checkout público: tarifa plana, umbral de envío gratis y recogida.</p>
            </div>
            <div class="grid grid-cols-1 xl:grid-cols-2 gap-3">
                <label class="flex items-center gap-3 rounded-[20px] border border-secondary/15 bg-white px-4 py-3">
                    <input x-model="settings.shipping_enabled" type="checkbox" class="<?php echo s(ui_field_classes('choice')); ?>" :disabled="!canManage">
                    <div>
                        <p class="font-semibold text-primary text-sm">Activar envío estándar</p>
                        <p class="text-xs text-secondary">Si se desactiva, el checkout ofrecerá solo recogida si está disponible.</p>
                    </div>
                </label>
                <label class="flex items-center gap-3 rounded-[20px] border border-secondary/15 bg-white px-4 py-3">
                    <input x-model="settings.shipping_pickup_enabled" type="checkbox" class="<?php echo s(ui_field_classes('choice')); ?>" :disabled="!canManage">
                    <div>
                        <p class="font-semibold text-primary text-sm">Permitir recogida</p>
                        <p class="text-xs text-secondary">Útil para tiendas físicas o retiro manual desde almacén.</p>
                    </div>
                </label>
                <label class="grid gap-2">
                    <span class="label-mono text-[10px] text-secondary">TARIFA PLANA ENVÍO (EUR)</span>
                    <input x-model="settings.shipping_flat_rate" type="number" min="0" step="0.01" class="<?php echo s(ui_field_classes('text')); ?>" :disabled="!canManage">
                </label>
                <label class="grid gap-2">
                    <span class="label-mono text-[10px] text-secondary">ENVÍO GRATIS DESDE (EUR)</span>
                    <input x-model="settings.shipping_free_over" type="number" min="0" step="0.01" class="<?php echo s(ui_field_classes('text')); ?>" :disabled="!canManage">
                </label>
                <label class="grid gap-2">
                    <span class="label-mono text-[10px] text-secondary">ETIQUETA RECOGIDA</span>
                    <input x-model="settings.shipping_pickup_label" class="<?php echo s(ui_field_classes('text')); ?>" :disabled="!canManage" placeholder="Recogida en tienda">
                </label>
                <label class="grid gap-2 xl:col-span-2">
                    <span class="label-mono text-[10px] text-secondary">PAÍSES ADMITIDOS</span>
                    <textarea x-model="settings.shipping_allowed_countries_text" class="<?php echo s(ui_field_classes('textarea')); ?>" :disabled="!canManage" placeholder="España&#10;Portugal"></textarea>
                    <span class="text-xs text-secondary">Uno por línea o separados por coma. El checkout validará la dirección contra esta lista.</span>
                </label>
            </div>
        </section>

        <div class="grid grid-cols-1 xl:grid-cols-2 gap-4">
            <section class="rounded-[22px] border border-secondary/15 bg-[#f8fafc] p-4 space-y-3">
                <div>
                    <p class="label-mono text-[10px] text-secondary mb-1">PORTADA · PRODUCTOS</p>
                    <p class="text-sm text-secondary">Selecciona el orden manual que quieres mostrar en home.</p>
                </div>
                <div class="max-h-72 overflow-y-auto space-y-2 pr-1">
                    <template x-for="product in products" :key="'home-product-' + product.id">
                        <label class="flex items-center gap-3 rounded-2xl border border-secondary/15 bg-white px-3 py-3 text-sm">
                            <input type="checkbox" class="<?php echo s(ui_field_classes('choice')); ?>" :disabled="!canManage" :checked="isHomeProductSelected(product.id)" @change="toggleHomeProduct(product.id, $event.target.checked)">
                            <div class="min-w-0">
                                <p class="font-semibold text-primary truncate" x-text="product.name"></p>
                                <p class="text-xs text-secondary" x-text="product.slug || product.sku || '-'"></p>
                            </div>
                        </label>
                    </template>
                </div>
            </section>

            <section class="rounded-[22px] border border-secondary/15 bg-[#f8fafc] p-4 space-y-3">
                <div>
                    <p class="label-mono text-[10px] text-secondary mb-1">PORTADA · CATEGORÍAS</p>
                    <p class="text-sm text-secondary">Si no eliges nada, el storefront sigue usando el fallback automático.</p>
                </div>
                <div class="max-h-72 overflow-y-auto space-y-2 pr-1">
                    <template x-for="category in categories" :key="'home-category-' + category.id">
                        <label class="flex items-center gap-3 rounded-2xl border border-secondary/15 bg-white px-3 py-3 text-sm">
                            <input type="checkbox" class="<?php echo s(ui_field_classes('choice')); ?>" :disabled="!canManage" :checked="isHomeCategorySelected(category.id)" @change="toggleHomeCategory(category.id, $event.target.checked)">
                            <div class="min-w-0">
                                <p class="font-semibold text-primary truncate" x-text="category.name"></p>
                                <p class="text-xs text-secondary" x-text="category.slug || '-'"></p>
                            </div>
                        </label>
                    </template>
                </div>
            </section>
        </div>
    </section>

    <?php if ($canManageCatalog): ?><dialog id="sb-prod-modal" data-core-pines-modal-root="1" class="backdrop:bg-black/40 w-full max-w-3xl rounded-[24px] p-0 border border-secondary/20">
        <form method="dialog" class="bg-white rounded-[24px] p-4 lg:p-5 space-y-4" @submit.prevent="saveProduct()">
            <div class="flex items-center justify-between gap-3">
                <div>
                    <p class="label-mono text-[10px] text-secondary" x-text="productForm.id ? 'EDITAR PRODUCTO' : 'NUEVO PRODUCTO'"></p>
                    <h3 class="font-bold text-lg text-primary" x-text="productForm.id ? (productForm.name || 'Producto') : 'Producto'"></h3>
                </div>
                <button type="button" @click="closeModal('sb-prod-modal')" class="<?php echo s(ui_button_classes('secondary', 'md')); ?>">Cerrar</button>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-3">
                <label class="grid gap-2">
                    <span class="label-mono text-[10px] text-secondary">NOMBRE</span>
                    <input x-model="productForm.name" class="<?php echo s(ui_field_classes('text')); ?>" required>
                </label>
                <label class="grid gap-2">
                    <span class="label-mono text-[10px] text-secondary">SLUG</span>
                    <input x-model="productForm.slug" class="<?php echo s(ui_field_classes('text')); ?>" placeholder="auto-desde-nombre">
                </label>
                <label class="grid gap-2">
                    <span class="label-mono text-[10px] text-secondary">SKU</span>
                    <input x-model="productForm.sku" class="<?php echo s(ui_field_classes('text')); ?>">
                </label>
                <label class="grid gap-2">
                    <span class="label-mono text-[10px] text-secondary">PRECIO</span>
                    <input x-model="productForm.price" type="number" min="0" step="0.01" class="<?php echo s(ui_field_classes('text')); ?>">
                </label>
                <label class="grid gap-2 lg:col-span-2">
                    <span class="label-mono text-[10px] text-secondary">URL IMAGEN</span>
                    <input x-model="productForm.image_url" class="<?php echo s(ui_field_classes('text')); ?>">
                </label>
                <label class="grid gap-2 lg:col-span-2">
                    <span class="label-mono text-[10px] text-secondary">DESCRIPCIÓN CORTA</span>
                    <textarea x-model="productForm.short_description" class="<?php echo s(ui_field_classes('textarea')); ?>"></textarea>
                </label>
                <label class="grid gap-2 lg:col-span-2">
                    <span class="label-mono text-[10px] text-secondary">DESCRIPCIÓN LARGA</span>
                    <textarea x-model="productForm.long_description" class="<?php echo s(ui_field_classes('textarea')); ?>"></textarea>
                </label>
                <label class="grid gap-2">
                    <span class="label-mono text-[10px] text-secondary">SEO TITLE</span>
                    <input x-model="productForm.seo_title" class="<?php echo s(ui_field_classes('text')); ?>">
                </label>
                <label class="grid gap-2">
                    <span class="label-mono text-[10px] text-secondary">ESTADO</span>
                    <select x-model="productForm.status" data-core-select data-core-select-engine="native" class="<?php echo s(ui_field_classes('select')); ?>">
                        <option value="active">Activo</option>
                        <option value="draft">Borrador</option>
                        <option value="archived">Archivado</option>
                    </select>
                </label>
                <label class="grid gap-2 lg:col-span-2">
                    <span class="label-mono text-[10px] text-secondary">SEO DESCRIPTION</span>
                    <textarea x-model="productForm.seo_description" class="<?php echo s(ui_field_classes('textarea')); ?>"></textarea>
                </label>
                <label class="grid gap-2">
                    <span class="label-mono text-[10px] text-secondary">ORDEN</span>
                    <input x-model="productForm.sort_order" type="number" class="<?php echo s(ui_field_classes('text')); ?>">
                </label>
                <label class="flex items-center gap-3 rounded-[20px] border border-secondary/15 bg-[#f8fafc] px-4 py-3">
                    <input x-model="productForm.is_featured" type="checkbox" class="<?php echo s(ui_field_classes('choice')); ?>">
                    <div>
                        <p class="font-semibold text-primary text-sm">Destacado</p>
                        <p class="text-xs text-secondary">Permite usarlo como fallback de portada.</p>
                    </div>
                </label>
            </div>

            <section class="rounded-[22px] border border-secondary/15 bg-[#f8fafc] p-4 space-y-3">
                <div>
                    <p class="label-mono text-[10px] text-secondary mb-1">CATEGORÍAS</p>
                    <p class="text-sm text-secondary">Selecciona una o varias categorías para este producto.</p>
                </div>
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-2 max-h-64 overflow-y-auto pr-1">
                    <template x-for="category in categories" :key="'prod-cat-' + category.id">
                        <label class="flex items-center gap-3 rounded-2xl border border-secondary/15 bg-white px-3 py-3 text-sm">
                            <input type="checkbox" class="<?php echo s(ui_field_classes('choice')); ?>" :checked="productHasCategory(category.id)" @change="toggleProductCategory(category.id, $event.target.checked)">
                            <div class="min-w-0">
                                <p class="font-semibold text-primary truncate" x-text="category.name"></p>
                                <p class="text-xs text-secondary" x-text="category.slug"></p>
                            </div>
                        </label>
                    </template>
                </div>
            </section>

            <button type="submit" class="<?php echo s(ui_button_classes('primary', 'md')); ?> w-full" :disabled="savingProduct">
                <span x-text="savingProduct ? 'Guardando...' : 'Guardar producto'"></span>
            </button>
        </form>
    </dialog><?php endif; ?>

    <?php if ($canManageCatalog): ?><dialog id="sb-cat-modal" data-core-pines-modal-root="1" class="backdrop:bg-black/40 w-full max-w-2xl rounded-[24px] p-0 border border-secondary/20">
        <form method="dialog" class="bg-white rounded-[24px] p-4 lg:p-5 space-y-4" @submit.prevent="saveCategory()">
            <div class="flex items-center justify-between gap-3">
                <div>
                    <p class="label-mono text-[10px] text-secondary" x-text="categoryForm.id ? 'EDITAR CATEGORÍA' : 'NUEVA CATEGORÍA'"></p>
                    <h3 class="font-bold text-lg text-primary" x-text="categoryForm.id ? (categoryForm.name || 'Categoría') : 'Categoría'"></h3>
                </div>
                <button type="button" @click="closeModal('sb-cat-modal')" class="<?php echo s(ui_button_classes('secondary', 'md')); ?>">Cerrar</button>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-3">
                <label class="grid gap-2">
                    <span class="label-mono text-[10px] text-secondary">NOMBRE</span>
                    <input x-model="categoryForm.name" class="<?php echo s(ui_field_classes('text')); ?>" required>
                </label>
                <label class="grid gap-2">
                    <span class="label-mono text-[10px] text-secondary">SLUG</span>
                    <input x-model="categoryForm.slug" class="<?php echo s(ui_field_classes('text')); ?>" placeholder="auto-desde-nombre">
                </label>
                <label class="grid gap-2 lg:col-span-2">
                    <span class="label-mono text-[10px] text-secondary">DESCRIPCIÓN</span>
                    <textarea x-model="categoryForm.description" class="<?php echo s(ui_field_classes('textarea')); ?>"></textarea>
                </label>
                <label class="grid gap-2 lg:col-span-2">
                    <span class="label-mono text-[10px] text-secondary">URL IMAGEN</span>
                    <input x-model="categoryForm.image_url" class="<?php echo s(ui_field_classes('text')); ?>">
                </label>
                <label class="grid gap-2">
                    <span class="label-mono text-[10px] text-secondary">PADRE</span>
                    <select x-model="categoryForm.parent_id" data-core-select data-core-select-engine="native" class="<?php echo s(ui_field_classes('select')); ?>">
                        <option value="0">Sin padre</option>
                        <template x-for="option in categoryParentOptions" :key="'parent-' + option.id">
                            <option :value="String(option.id)" x-text="option.name + ' (' + option.slug + ')'"></option>
                        </template>
                    </select>
                </label>
                <label class="grid gap-2">
                    <span class="label-mono text-[10px] text-secondary">ESTADO</span>
                    <select x-model="categoryForm.status" data-core-select data-core-select-engine="native" class="<?php echo s(ui_field_classes('select')); ?>">
                        <option value="active">Activa</option>
                        <option value="draft">Borrador</option>
                        <option value="archived">Archivada</option>
                    </select>
                </label>
                <label class="grid gap-2">
                    <span class="label-mono text-[10px] text-secondary">ORDEN</span>
                    <input x-model="categoryForm.sort_order" type="number" class="<?php echo s(ui_field_classes('text')); ?>">
                </label>
                <label class="flex items-center gap-3 rounded-[20px] border border-secondary/15 bg-[#f8fafc] px-4 py-3">
                    <input x-model="categoryForm.is_featured" type="checkbox" class="<?php echo s(ui_field_classes('choice')); ?>">
                    <div>
                        <p class="font-semibold text-primary text-sm">Destacada en portada</p>
                        <p class="text-xs text-secondary">Se usa como fallback si no hay selección manual.</p>
                    </div>
                </label>
                <label class="grid gap-2 lg:col-span-2">
                    <span class="label-mono text-[10px] text-secondary">SEO TITLE</span>
                    <input x-model="categoryForm.seo_title" class="<?php echo s(ui_field_classes('text')); ?>">
                </label>
                <label class="grid gap-2 lg:col-span-2">
                    <span class="label-mono text-[10px] text-secondary">SEO DESCRIPTION</span>
                    <textarea x-model="categoryForm.seo_description" class="<?php echo s(ui_field_classes('textarea')); ?>"></textarea>
                </label>
            </div>

            <button type="submit" class="<?php echo s(ui_button_classes('primary', 'md')); ?> w-full" :disabled="savingCategory">
                <span x-text="savingCategory ? 'Guardando...' : 'Guardar categoría'"></span>
            </button>
        </form>
    </dialog><?php endif; ?>
</div>

<script>
function storeBuilderCatalog() {
  return {
    canManage: <?php echo $canManageCatalog ? 'true' : 'false'; ?>,
    tab: 'products',
    loadingProducts: false,
    loadingCategories: false,
    savingProduct: false,
    savingCategory: false,
    savingSettings: false,
    error: '',
    products: [],
    categories: [],
    settings: {
      store_name: '',
      store_tagline: '',
      hero_title: '',
      hero_text: '',
      hero_cta_label: '',
      hero_cta_link: '',
      seo_title: '',
      seo_description: '',
      shipping_enabled: true,
      shipping_flat_rate: '4.95',
      shipping_free_over: '100.00',
      shipping_pickup_enabled: true,
      shipping_pickup_label: 'Recogida en tienda',
      shipping_allowed_countries_text: 'España',
      home_product_ids: [],
      home_category_ids: []
    },
    productFilters: {
      query: '',
      status: '',
      featured: '',
      sort: 'sort_order'
    },
    categoryFilters: {
      query: '',
      status: '',
      featured: ''
    },
    productForm: {},
    categoryForm: {},
    init() {
      this.resetProductForm();
      this.resetCategoryForm();
      this.loadAll();
    },
    async fetchJson(url, method = 'GET', payload = null) {
      const options = { method, credentials: 'same-origin' };
      if (payload) {
        const fd = new FormData();
        Object.keys(payload).forEach((key) => {
          fd.append(key, payload[key]);
        });
        options.body = fd;
      }
      const rsp = await fetch(url, options);
      const data = await rsp.json().catch(() => ({ ok: false, error: 'Respuesta inválida' }));
      if (!rsp.ok || !data.ok) throw new Error(data.error || 'Error');
      return data;
    },
    toast(message, type) {
      if (window.crmToast) return window.crmToast(message, type);
      if (window.showToast) return window.showToast(message, type);
      console.log(`[${type || 'info'}] ${message}`);
    },
    async loadAll() {
      await Promise.all([this.loadCategories(), this.loadProducts(), this.loadSettings()]);
    },
    async loadProducts() {
      this.loadingProducts = true;
      this.error = '';
      try {
        const data = await this.fetchJson('router.php?view=store_builder_catalog&action=list_products&ajax=1');
        this.products = Array.isArray(data.products) ? data.products : [];
      } catch (e) {
        this.error = (e && e.message) ? e.message : 'No se pudieron cargar los productos';
        this.toast(this.error, 'error');
      } finally {
        this.loadingProducts = false;
      }
    },
    async loadCategories() {
      this.loadingCategories = true;
      this.error = '';
      try {
        const data = await this.fetchJson('router.php?view=store_builder_catalog&action=list_categories&ajax=1');
        this.categories = Array.isArray(data.categories) ? data.categories : [];
      } catch (e) {
        this.error = (e && e.message) ? e.message : 'No se pudieron cargar las categorías';
        this.toast(this.error, 'error');
      } finally {
        this.loadingCategories = false;
      }
    },
    async loadSettings() {
      this.error = '';
      try {
        const data = await this.fetchJson('router.php?view=store_builder_catalog&action=list_settings&ajax=1');
        const settings = data.settings || {};
        this.settings = {
          store_name: String(settings.store_name || ''),
          store_tagline: String(settings.store_tagline || ''),
          hero_title: String(settings.hero_title || ''),
          hero_text: String(settings.hero_text || ''),
          hero_cta_label: String(settings.hero_cta_label || ''),
          hero_cta_link: String(settings.hero_cta_link || ''),
          seo_title: String(settings.seo_title || ''),
          seo_description: String(settings.seo_description || ''),
          shipping_enabled: Number(settings.shipping_enabled || 0) === 1,
          shipping_flat_rate: this.centsToDecimal(settings.shipping_flat_rate_cents || 0),
          shipping_free_over: this.centsToDecimal(settings.shipping_free_over_cents || 0),
          shipping_pickup_enabled: Number(settings.shipping_pickup_enabled || 0) === 1,
          shipping_pickup_label: String(settings.shipping_pickup_label || 'Recogida en tienda'),
          shipping_allowed_countries_text: Array.isArray(settings.shipping_allowed_countries) ? settings.shipping_allowed_countries.join('\n') : 'España',
          home_product_ids: Array.isArray(settings.home_product_ids) ? settings.home_product_ids.map((v) => Number(v)).filter(Boolean) : [],
          home_category_ids: Array.isArray(settings.home_category_ids) ? settings.home_category_ids.map((v) => Number(v)).filter(Boolean) : []
        };
      } catch (e) {
        this.error = (e && e.message) ? e.message : 'No se pudieron cargar los ajustes';
        this.toast(this.error, 'error');
      }
    },
    formatMoney(value) {
      return Number(value || 0).toFixed(2).replace('.', ',') + ' EUR';
    },
    centsToDecimal(value) {
      return (Number(value || 0) / 100).toFixed(2);
    },
    fallbackImage(label) {
      const safe = encodeURIComponent(String(label || 'Store Builder'));
      return `data:image/svg+xml;utf8,<svg xmlns="http://www.w3.org/2000/svg" width="640" height="400"><rect width="100%" height="100%" fill="%23e2e8f0"/><text x="50%" y="52%" dominant-baseline="middle" text-anchor="middle" font-family="Arial,sans-serif" font-size="24" fill="%2364758b">${safe}</text></svg>`;
    },
    prettyStatus(status) {
      const s = String(status || '').toLowerCase();
      if (s === 'active') return 'Activo';
      if (s === 'draft') return 'Borrador';
      if (s === 'archived') return 'Archivado';
      return status || 'Sin estado';
    },
    hasActiveProductFilters() {
      return !!(this.productFilters.query.trim() || this.productFilters.status || this.productFilters.featured || this.productFilters.sort !== 'sort_order');
    },
    clearProductFilters() {
      this.productFilters.query = '';
      this.productFilters.status = '';
      this.productFilters.featured = '';
      this.productFilters.sort = 'sort_order';
    },
    hasActiveCategoryFilters() {
      return !!(this.categoryFilters.query.trim() || this.categoryFilters.status || this.categoryFilters.featured);
    },
    clearCategoryFilters() {
      this.categoryFilters.query = '';
      this.categoryFilters.status = '';
      this.categoryFilters.featured = '';
    },
    get productStats() {
      return {
        total: this.products.length,
        active: this.products.filter((p) => String(p.status || '').toLowerCase() === 'active').length,
        featured: this.products.filter((p) => Number(p.is_featured || 0) === 1).length
      };
    },
    get categoryStats() {
      return {
        total: this.categories.length,
        active: this.categories.filter((c) => String(c.status || '').toLowerCase() === 'active').length,
        featured: this.categories.filter((c) => Number(c.is_featured || 0) === 1).length
      };
    },
    matchProduct(product) {
      const query = this.productFilters.query.trim().toLowerCase();
      const status = this.productFilters.status;
      const featured = this.productFilters.featured;
      if (status && String(product.status || '') !== status) return false;
      if (featured === 'featured' && Number(product.is_featured || 0) !== 1) return false;
      if (featured === 'normal' && Number(product.is_featured || 0) === 1) return false;
      if (!query) return true;
      const categories = Array.isArray(product.categories) ? product.categories.map((c) => c.name || '').join(' ') : '';
      const haystack = [
        product.name || '',
        product.slug || '',
        product.sku || '',
        product.short_description || '',
        product.long_description || '',
        categories
      ].join(' ').toLowerCase();
      return haystack.includes(query);
    },
    sortProducts(list) {
      const copy = Array.isArray(list) ? [...list] : [];
      const mode = this.productFilters.sort;
      if (mode === 'name_asc') return copy.sort((a, b) => String(a.name || '').localeCompare(String(b.name || ''), 'es'));
      if (mode === 'price_desc') return copy.sort((a, b) => Number(b.price || 0) - Number(a.price || 0));
      if (mode === 'price_asc') return copy.sort((a, b) => Number(a.price || 0) - Number(b.price || 0));
      if (mode === 'recent') return copy.sort((a, b) => Number(b.id || 0) - Number(a.id || 0));
      return copy.sort((a, b) => {
        const sortCmp = Number(a.sort_order || 0) - Number(b.sort_order || 0);
        if (sortCmp !== 0) return sortCmp;
        return Number(b.id || 0) - Number(a.id || 0);
      });
    },
    get filteredProducts() {
      return this.sortProducts(this.products.filter((product) => this.matchProduct(product)));
    },
    matchCategory(category) {
      const query = this.categoryFilters.query.trim().toLowerCase();
      const status = this.categoryFilters.status;
      const featured = this.categoryFilters.featured;
      if (status && String(category.status || '') !== status) return false;
      if (featured === 'featured' && Number(category.is_featured || 0) !== 1) return false;
      if (featured === 'normal' && Number(category.is_featured || 0) === 1) return false;
      if (!query) return true;
      const parentName = this.findCategoryName(category.parent_id);
      const haystack = [
        category.name || '',
        category.slug || '',
        category.description || '',
        parentName
      ].join(' ').toLowerCase();
      return haystack.includes(query);
    },
    categoryDepth(categoryId, seen = new Set()) {
      const id = Number(categoryId || 0);
      if (!id || seen.has(id)) return 0;
      seen.add(id);
      const category = this.categories.find((c) => Number(c.id || 0) === id);
      if (!category || !Number(category.parent_id || 0)) return 0;
      return 1 + this.categoryDepth(category.parent_id, seen);
    },
    categoryDepthStyle(category) {
      const depth = Math.min(this.categoryDepth(category.id), 4);
      return depth > 0 ? `margin-left:${depth * 18}px` : '';
    },
    findCategoryName(id) {
      const found = this.categories.find((c) => Number(c.id || 0) === Number(id || 0));
      return found ? String(found.name || '') : '';
    },
    get filteredCategories() {
      return this.categories
        .filter((category) => this.matchCategory(category))
        .map((category) => ({
          ...category,
          parent_name: this.findCategoryName(category.parent_id)
        }))
        .sort((a, b) => {
          const sortCmp = Number(a.sort_order || 0) - Number(b.sort_order || 0);
          if (sortCmp !== 0) return sortCmp;
          return Number(a.id || 0) - Number(b.id || 0);
        });
    },
    get categoryParentOptions() {
      const currentId = Number(this.categoryForm.id || 0);
      return this.categories.filter((category) => Number(category.id || 0) !== currentId);
    },
    resetProductForm() {
      this.productForm = {
        id: '',
        name: '',
        slug: '',
        sku: '',
        price: '0',
        image_url: '',
        short_description: '',
        long_description: '',
        status: 'active',
        is_featured: false,
        sort_order: '0',
        seo_title: '',
        seo_description: '',
        category_ids: []
      };
    },
    resetCategoryForm() {
      this.categoryForm = {
        id: '',
        name: '',
        slug: '',
        description: '',
        image_url: '',
        parent_id: '0',
        status: 'active',
        is_featured: false,
        sort_order: '0',
        seo_title: '',
        seo_description: ''
      };
    },
    openModal(id) {
      const dialog = document.getElementById(id);
      if (!dialog) return;
      if (window.CorePines && typeof window.CorePines.mountModals === 'function') {
        window.CorePines.mountModals(this.$root);
      }
      if (window.CorePines && typeof window.CorePines.openModal === 'function') {
        window.CorePines.openModal(dialog);
      } else if (typeof dialog.showModal === 'function') {
        dialog.showModal();
      }
    },
    closeModal(id) {
      const dialog = document.getElementById(id);
      if (!dialog) return;
      if (window.CorePines && typeof window.CorePines.closeModal === 'function') {
        window.CorePines.closeModal(dialog);
      } else if (typeof dialog.close === 'function') {
        dialog.close();
      }
    },
    openProductCreate() {
      this.resetProductForm();
      this.openModal('sb-prod-modal');
    },
    openProductEdit(product) {
      this.productForm = {
        id: String(product.id || ''),
        name: String(product.name || ''),
        slug: String(product.slug || ''),
        sku: String(product.sku || ''),
        price: String(product.price ?? '0'),
        image_url: String(product.image_url || ''),
        short_description: String(product.short_description || ''),
        long_description: String(product.long_description || ''),
        status: String(product.status || 'active'),
        is_featured: Number(product.is_featured || 0) === 1,
        sort_order: String(product.sort_order || '0'),
        seo_title: String(product.seo_title || ''),
        seo_description: String(product.seo_description || ''),
        category_ids: Array.isArray(product.category_ids) ? product.category_ids.map((v) => Number(v)).filter(Boolean) : []
      };
      this.openModal('sb-prod-modal');
    },
    productHasCategory(categoryId) {
      return Array.isArray(this.productForm.category_ids) && this.productForm.category_ids.includes(Number(categoryId));
    },
    toggleProductCategory(categoryId, checked) {
      const id = Number(categoryId);
      const current = new Set(Array.isArray(this.productForm.category_ids) ? this.productForm.category_ids.map((v) => Number(v)) : []);
      if (checked) current.add(id);
      else current.delete(id);
      this.productForm.category_ids = [...current];
    },
    async saveProduct() {
      this.savingProduct = true;
      try {
        await this.fetchJson('router.php?view=store_builder_catalog&action=save_product&ajax=1', 'POST', {
          id: this.productForm.id,
          name: this.productForm.name.trim(),
          slug: this.productForm.slug.trim(),
          sku: this.productForm.sku.trim(),
          price: this.productForm.price,
          image_url: this.productForm.image_url.trim(),
          short_description: this.productForm.short_description.trim(),
          long_description: this.productForm.long_description.trim(),
          seo_title: this.productForm.seo_title.trim(),
          seo_description: this.productForm.seo_description.trim(),
          status: this.productForm.status,
          sort_order: this.productForm.sort_order,
          is_featured: this.productForm.is_featured ? '1' : '0',
          category_ids: (this.productForm.category_ids || []).join(',')
        });
        await this.loadProducts();
        this.closeModal('sb-prod-modal');
        this.resetProductForm();
        this.toast('Producto guardado', 'success');
      } catch (e) {
        this.toast((e && e.message) ? e.message : 'No se pudo guardar el producto', 'error');
      } finally {
        this.savingProduct = false;
      }
    },
    async deleteProduct(product) {
      if (!confirm(`¿Eliminar producto "${product.name || 'sin nombre'}"?`)) return;
      try {
        await this.fetchJson('router.php?view=store_builder_catalog&action=delete_product&ajax=1', 'POST', { id: product.id });
        await this.loadProducts();
        this.toast('Producto eliminado', 'success');
      } catch (e) {
        this.toast((e && e.message) ? e.message : 'No se pudo eliminar el producto', 'error');
      }
    },
    openCategoryCreate() {
      this.resetCategoryForm();
      this.openModal('sb-cat-modal');
    },
    openCategoryEdit(category) {
      this.categoryForm = {
        id: String(category.id || ''),
        name: String(category.name || ''),
        slug: String(category.slug || ''),
        description: String(category.description || ''),
        image_url: String(category.image_url || ''),
        parent_id: String(category.parent_id || '0'),
        status: String(category.status || 'active'),
        is_featured: Number(category.is_featured || 0) === 1,
        sort_order: String(category.sort_order || '0'),
        seo_title: String(category.seo_title || ''),
        seo_description: String(category.seo_description || '')
      };
      this.openModal('sb-cat-modal');
    },
    async saveCategory() {
      this.savingCategory = true;
      try {
        await this.fetchJson('router.php?view=store_builder_catalog&action=save_category&ajax=1', 'POST', {
          id: this.categoryForm.id,
          name: this.categoryForm.name.trim(),
          slug: this.categoryForm.slug.trim(),
          description: this.categoryForm.description.trim(),
          image_url: this.categoryForm.image_url.trim(),
          parent_id: this.categoryForm.parent_id,
          status: this.categoryForm.status,
          is_featured: this.categoryForm.is_featured ? '1' : '0',
          sort_order: this.categoryForm.sort_order,
          seo_title: this.categoryForm.seo_title.trim(),
          seo_description: this.categoryForm.seo_description.trim()
        });
        await this.loadCategories();
        this.closeModal('sb-cat-modal');
        this.resetCategoryForm();
        this.toast('Categoría guardada', 'success');
      } catch (e) {
        this.toast((e && e.message) ? e.message : 'No se pudo guardar la categoría', 'error');
      } finally {
        this.savingCategory = false;
      }
    },
    async deleteCategory(category) {
      if (!confirm(`¿Eliminar categoría "${category.name || 'sin nombre'}"?`)) return;
      try {
        await this.fetchJson('router.php?view=store_builder_catalog&action=delete_category&ajax=1', 'POST', { id: category.id });
        await this.loadCategories();
        this.toast('Categoría eliminada', 'success');
      } catch (e) {
        this.toast((e && e.message) ? e.message : 'No se pudo eliminar la categoría', 'error');
      }
    },
    isHomeProductSelected(id) {
      return Array.isArray(this.settings.home_product_ids) && this.settings.home_product_ids.includes(Number(id));
    },
    toggleHomeProduct(id, checked) {
      const current = new Set(Array.isArray(this.settings.home_product_ids) ? this.settings.home_product_ids.map((v) => Number(v)) : []);
      if (checked) current.add(Number(id));
      else current.delete(Number(id));
      this.settings.home_product_ids = [...current];
    },
    isHomeCategorySelected(id) {
      return Array.isArray(this.settings.home_category_ids) && this.settings.home_category_ids.includes(Number(id));
    },
    toggleHomeCategory(id, checked) {
      const current = new Set(Array.isArray(this.settings.home_category_ids) ? this.settings.home_category_ids.map((v) => Number(v)) : []);
      if (checked) current.add(Number(id));
      else current.delete(Number(id));
      this.settings.home_category_ids = [...current];
    },
    async saveSettings() {
      this.savingSettings = true;
      try {
        await this.fetchJson('router.php?view=store_builder_catalog&action=save_settings&ajax=1', 'POST', {
          store_name: this.settings.store_name.trim(),
          store_tagline: this.settings.store_tagline.trim(),
          hero_title: this.settings.hero_title.trim(),
          hero_text: this.settings.hero_text.trim(),
          hero_cta_label: this.settings.hero_cta_label.trim(),
          hero_cta_link: this.settings.hero_cta_link.trim(),
          seo_title: this.settings.seo_title.trim(),
          seo_description: this.settings.seo_description.trim(),
          shipping_enabled: this.settings.shipping_enabled ? '1' : '0',
          shipping_flat_rate: this.settings.shipping_flat_rate,
          shipping_free_over: this.settings.shipping_free_over,
          shipping_pickup_enabled: this.settings.shipping_pickup_enabled ? '1' : '0',
          shipping_pickup_label: this.settings.shipping_pickup_label.trim(),
          shipping_allowed_countries: this.settings.shipping_allowed_countries_text.trim(),
          home_product_ids: (this.settings.home_product_ids || []).join(','),
          home_category_ids: (this.settings.home_category_ids || []).join(',')
        });
        this.toast('Ajustes guardados', 'success');
      } catch (e) {
        this.toast((e && e.message) ? e.message : 'No se pudieron guardar los ajustes', 'error');
      } finally {
        this.savingSettings = false;
      }
    }
  };
}
</script>
