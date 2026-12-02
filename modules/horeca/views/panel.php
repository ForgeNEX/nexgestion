<?php
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../../../helpers.php';
require_once __DIR__ . '/../lib/schema.php';

horeca_ensure_schema($pdo);

$actionOk = null;
$actionError = null;
$actionMessage = '';
if (isset($module_action_result) && is_array($module_action_result)) {
    $actionOk = (bool) ($module_action_result['ok'] ?? false);
    $actionError = trim((string) ($module_action_result['error'] ?? ''));
    $actionMessage = (string) ($module_action_result['message'] ?? 'Cambios guardados.');
}

$menus = $pdo->query('SELECT * FROM mod_horeca_menus ORDER BY id ASC')->fetchAll(PDO::FETCH_ASSOC) ?: [];
$selectedMenuId = (int) ($_GET['menu_id'] ?? 0);
if ($selectedMenuId <= 0 && !empty($menus)) {
    $selectedMenuId = (int) $menus[0]['id'];
}
$selectedMenu = null;
foreach ($menus as $m) {
    if ((int) ($m['id'] ?? 0) === $selectedMenuId) {
        $selectedMenu = $m;
        break;
    }
}
if ($selectedMenu === null && !empty($menus)) {
    $selectedMenu = $menus[0];
    $selectedMenuId = (int) $selectedMenu['id'];
}

$categories = [];
$items = [];
if ($selectedMenuId > 0) {
    $stmtC = $pdo->prepare('SELECT * FROM mod_horeca_categories WHERE menu_id = ? ORDER BY sort_order ASC, id ASC');
    $stmtC->execute([$selectedMenuId]);
    $categories = $stmtC->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $stmtI = $pdo->prepare('SELECT i.*, c.name as category_name FROM mod_horeca_items i JOIN mod_horeca_categories c ON i.category_id = c.id WHERE i.menu_id = ? ORDER BY c.sort_order ASC, i.sort_order ASC');
    $stmtI->execute([$selectedMenuId]);
    $items = $stmtI->fetchAll(PDO::FETCH_ASSOC) ?: [];
}

$scheme = ((string) ($_SERVER['HTTPS'] ?? '') !== '' && (string) ($_SERVER['HTTPS'] ?? '') !== 'off') ? 'https' : 'http';
$host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
$slug = (string) ($selectedMenu['slug'] ?? 'menu-principal');
$publicPath = app_public_url('menu', ['carta' => $slug]);
$publicAbsolute = $scheme . '://' . $host . $publicPath;
$waPhone = trim((string) ($selectedMenu['whatsapp_phone'] ?? ''));
$waUrl = $waPhone !== '' ? ('https://wa.me/' . rawurlencode(preg_replace('/[^0-9]/', '', $waPhone) ?? '') . '?text=' . rawurlencode('Hola, quiero información sobre la carta: ' . $publicAbsolute)) : '';

$allergensList = [
    'gluten' => 'Gluten', 'crustaceos' => 'Crustáceos', 'huevos' => 'Huevos', 'pescado' => 'Pescado',
    'cacahuetes' => 'Cacahuetes', 'soja' => 'Soja', 'lacteos' => 'Lácteos', 'frutos_cascara' => 'Frutos de cáscara',
    'apio' => 'Apio', 'mostaza' => 'Mostaza', 'sesamo' => 'Sésamo', 'sulfitos' => 'Sulfitos',
    'altramuces' => 'Altramuces', 'moluscos' => 'Moluscos'
];
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Carta Digital';
    $moduleHeroDescription = 'Gestión operativa de Carta Digital.';
    $moduleHeroActionsHtml = '';
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>

<div x-data="{ tab: 'items', itemModal: false, catModal: false, publicModal: false, menuModal: false, activeItem: {}, activeCat: {} }" class="animate-in fade-in slide-in-from-bottom-2 duration-500 space-y-6">
    <?php if ($actionOk === true): ?>
        <div class="bg-emerald-500/10 border border-emerald-500/30 rounded-md px-4 py-3"><p class="label-mono text-[10px] text-emerald-700"><?php echo s($actionMessage); ?></p></div>
    <?php elseif (!empty($actionError)): ?>
        <div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3"><p class="label-mono text-[10px] text-red-700"><?php echo s($actionError); ?></p></div>
    <?php endif; ?>

    <div class="flex flex-col md:flex-row md:items-end justify-between gap-4">
        <div class="flex gap-2 flex-wrap">
            <button type="button" @click="menuModal = true" class="px-4 py-2 rounded-md border border-secondary/30 text-primary bg-surface font-display font-bold text-sm uppercase">+ Nueva carta</button>
            <button type="button" @click="publicModal = true" class="px-4 py-2 rounded-md border border-tertiary/50 text-tertiary bg-tertiary/10 font-display font-bold text-sm uppercase"><i data-core-icon="qr-code" class="w-4 h-4 mr-2"></i>Ver menú público</button>
        </div>
    </div>

    <div class="bg-surface border border-secondary/10 rounded-lg p-4 flex flex-col md:flex-row gap-3 md:items-end">
        <form method="get" action="admin.php" class="flex-1 grid grid-cols-1 md:grid-cols-3 gap-3">
            <input type="hidden" name="view" value="horeca_panel">
            <div class="md:col-span-2">
                <label class="label-mono text-[10px] text-secondary block mb-1">Carta activa</label>
                <select name="menu_id" onchange="this.form.submit()" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20">
                    <?php foreach ($menus as $menu): ?>
                        <option value="<?php echo (int) $menu['id']; ?>" <?php echo ((int) $menu['id'] === $selectedMenuId) ? 'selected' : ''; ?>><?php echo s((string) $menu['name']); ?> (<?php echo s((string) $menu['slug']); ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="label-mono text-[10px] text-secondary block mb-1">Impuesto</label>
                <div class="text-sm font-bold text-primary"><?php echo number_format((float) ($selectedMenu['tax_rate'] ?? 21), 2); ?>%</div>
            </div>
        </form>
        <?php if ($selectedMenuId > 0): ?>
            <form hx-post="router.php?view=horeca_panel&action=delete_menu" hx-target="#main-content" hx-confirm="¿Eliminar esta carta completa con sus categorías y platos?" class="inline">
                <input type="hidden" name="menu_id" value="<?php echo $selectedMenuId; ?>">
                <button type="submit" class="px-3 py-2 rounded-md border border-red-500/30 text-red-700 label-mono text-[10px]">Eliminar carta</button>
            </form>
        <?php endif; ?>
    </div>

    <div class="flex border-b border-secondary/10 gap-6 mb-6">
        <button @click="tab = 'items'" :class="tab === 'items' ? 'border-primary text-primary' : 'border-transparent text-secondary hover:text-primary'" class="pb-2 border-b-2 font-display font-bold uppercase transition-all">Platos y Bebidas</button>
        <button @click="tab = 'categories'" :class="tab === 'categories' ? 'border-primary text-primary' : 'border-transparent text-secondary hover:text-primary'" class="pb-2 border-b-2 font-display font-bold uppercase transition-all">Categorías</button>
        <button @click="tab = 'settings'" :class="tab === 'settings' ? 'border-primary text-primary' : 'border-transparent text-secondary hover:text-primary'" class="pb-2 border-b-2 font-display font-bold uppercase transition-all">Ajustes</button>
    </div>

    <section x-show="tab === 'items'" class="space-y-4">
        <div class="flex justify-end"><button @click="activeItem = {id:0, menu_id:<?php echo $selectedMenuId; ?>, name:'', description:'', price:0, allergens:'', is_active:1, is_sold_out:0, sort_order:100}; itemModal = true;" class="px-4 py-2 rounded-md bg-tertiary text-white font-display font-bold text-sm uppercase tracking-tight">+ Añadir plato</button></div>
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
            <?php foreach ($items as $item): ?>
            <article class="bg-surface rounded-lg border border-secondary/10 overflow-hidden flex flex-col">
                <div class="p-4 flex-1 flex flex-col">
                    <div class="flex justify-between items-start mb-2"><div><h3 class="font-display font-bold text-primary leading-tight"><?php echo s($item['name']); ?></h3><p class="label-mono text-[9px] text-secondary uppercase"><?php echo s($item['category_name']); ?></p></div><p class="text-lg font-bold text-tertiary"><?php echo number_format((float)$item['price'], 2); ?> €</p></div>
                    <p class="text-xs text-secondary mb-3 line-clamp-2 flex-1"><?php echo s((string) $item['description']); ?></p>
                    <div class="flex items-center justify-end gap-2 border-t border-secondary/10 pt-3 mt-auto">
                        <button type="button" @click="activeItem = JSON.parse($el.dataset.item); itemModal = true;" data-item="<?php echo htmlspecialchars(json_encode($item), ENT_QUOTES, 'UTF-8'); ?>" class="px-3 py-1 rounded-xs border border-secondary/20 text-secondary label-mono text-[9px]">Editar</button>
                        <form hx-post="router.php?view=horeca_panel&action=delete_item" hx-target="#main-content" hx-confirm="¿Borrar este producto?" class="inline"><input type="hidden" name="menu_id" value="<?php echo $selectedMenuId; ?>"><input type="hidden" name="id" value="<?php echo (int) $item['id']; ?>"><button type="submit" class="px-3 py-1 rounded-xs border border-red-500/30 text-red-700 label-mono text-[9px]">Eliminar</button></form>
                    </div>
                </div>
            </article>
            <?php endforeach; ?>
        </div>
    </section>

    <section x-show="tab === 'categories'" style="display:none" class="space-y-4">
        <div class="flex justify-end"><button @click="activeCat = {id:0, menu_id:<?php echo $selectedMenuId; ?>, name:'', sort_order:100, is_active:1}; catModal = true;" class="px-4 py-2 rounded-md bg-tertiary text-white font-display font-bold text-sm uppercase tracking-tight">+ Añadir categoría</button></div>
        <div class="bg-surface rounded-lg border border-secondary/10 p-2 space-y-2">
            <?php foreach ($categories as $cat): ?>
            <div class="flex items-center justify-between px-3 py-2 border border-secondary/10 rounded-md">
                <div><p class="font-bold text-primary"><?php echo s($cat['name']); ?></p><p class="label-mono text-[9px] text-secondary">Orden: <?php echo (int) $cat['sort_order']; ?></p></div>
                <div class="flex gap-2">
                    <button type="button" @click="activeCat = JSON.parse($el.dataset.cat); catModal = true;" data-cat="<?php echo htmlspecialchars(json_encode($cat), ENT_QUOTES, 'UTF-8'); ?>" class="px-3 py-1 rounded-xs border border-secondary/20 text-secondary label-mono text-[9px]">Editar</button>
                    <form hx-post="router.php?view=horeca_panel&action=delete_category" hx-target="#main-content" hx-confirm="¿Borrar esta categoría?" class="inline"><input type="hidden" name="menu_id" value="<?php echo $selectedMenuId; ?>"><input type="hidden" name="id" value="<?php echo (int) $cat['id']; ?>"><button type="submit" class="px-3 py-1 rounded-xs border border-red-500/30 text-red-700 label-mono text-[9px]">Eliminar</button></form>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </section>

    <section x-show="tab === 'settings'" style="display:none" class="space-y-4">
        <form hx-post="router.php?view=horeca_panel&action=save_settings" hx-target="#main-content" class="bg-surface rounded-lg border border-secondary/10 p-6 space-y-5 max-w-4xl">
            <input type="hidden" name="menu_id" value="<?php echo $selectedMenuId; ?>">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div><label class="label-mono text-[10px] text-secondary block mb-1">Nombre carta</label><input type="text" name="menu_name" value="<?php echo s((string) ($selectedMenu['name'] ?? '')); ?>" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20"></div>
                <div><label class="label-mono text-[10px] text-secondary block mb-1">Slug URL</label><input type="text" name="slug" value="<?php echo s((string) ($selectedMenu['slug'] ?? '')); ?>" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20"></div>
                <div><label class="label-mono text-[10px] text-secondary block mb-1">Nombre negocio</label><input type="text" name="restaurant_name" value="<?php echo s((string) ($selectedMenu['restaurant_name'] ?? '')); ?>" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20"></div>
                <div><label class="label-mono text-[10px] text-secondary block mb-1">Impuesto (%)</label><input type="number" step="0.01" min="0" max="99.99" name="tax_rate" value="<?php echo s((string) ($selectedMenu['tax_rate'] ?? '21.00')); ?>" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20"></div>
                <div><label class="label-mono text-[10px] text-secondary block mb-1">Color cabecera</label><input type="color" name="accent_color" value="<?php echo s((string) ($selectedMenu['accent_color'] ?? '#8c6b4a')); ?>" class="w-full h-10 bg-neutral px-2 py-1 rounded-md border border-secondary/20"></div>
                <div><label class="label-mono text-[10px] text-secondary block mb-1">WhatsApp (ej: 34600111222)</label><input type="text" name="whatsapp_phone" value="<?php echo s((string) ($selectedMenu['whatsapp_phone'] ?? '')); ?>" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20"></div>
                <div class="md:col-span-2"><label class="label-mono text-[10px] text-secondary block mb-1">Imagen de fondo cabecera (URL o ruta)</label><input type="text" name="header_bg_image" value="<?php echo s((string) ($selectedMenu['header_bg_image'] ?? '')); ?>" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20" placeholder="https://... o uploads/..."></div>
                <div><label class="label-mono text-[10px] text-secondary block mb-1">Decoración SVG</label><select name="header_svg_theme" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20"><?php $svgTheme=(string)($selectedMenu['header_svg_theme']??'food'); ?><option value="food" <?php echo $svgTheme==='food'?'selected':''; ?>>Food icons</option><option value="minimal" <?php echo $svgTheme==='minimal'?'selected':''; ?>>Minimal</option><option value="elegant" <?php echo $svgTheme==='elegant'?'selected':''; ?>>Elegant</option><option value="none" <?php echo $svgTheme==='none'?'selected':''; ?>>Sin decoración</option></select></div>
            </div>
            <label class="flex items-center gap-2"><input type="checkbox" name="show_prices_with_tax" value="1" <?php echo ((int) ($selectedMenu['show_prices_with_tax'] ?? 1) === 1) ? 'checked' : ''; ?>><span class="label-mono text-[10px] text-primary">Mostrar precios con impuesto incluido</span></label>
            <div class="rounded-md border border-secondary/20 bg-neutral/40 px-3 py-2"><p class="label-mono text-[10px] text-secondary">URL pública</p><p class="text-sm font-bold text-primary break-all"><?php echo s($publicAbsolute); ?></p></div>
            <div class="flex justify-end"><button type="submit" class="px-6 py-2 rounded-md bg-tertiary text-white font-display font-bold text-sm uppercase">Guardar ajustes</button></div>
        </form>
    </section>

    <div x-show="itemModal" style="display:none" class="fixed inset-0 bg-black/60 z-50 flex items-center justify-center backdrop-blur-xs p-4">
        <div @click.away="itemModal=false" class="bg-surface rounded-xl shadow-2xl w-full max-w-2xl max-h-[90vh] overflow-y-auto border border-secondary/20 p-6">
            <h3 class="font-display font-bold text-xl text-primary mb-4" x-text="activeItem.id > 0 ? 'Editar plato' : 'Nuevo plato'"></h3>
            <form hx-post="router.php?view=horeca_panel&action=save_item" hx-target="#main-content" hx-encoding="multipart/form-data" class="space-y-4">
                <input type="hidden" name="menu_id" value="<?php echo $selectedMenuId; ?>">
                <input type="hidden" name="id" :value="activeItem.id">

                <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                    <input type="text" name="name" x-model="activeItem.name" required class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20" placeholder="Nombre">
                    <select name="category_id" x-model="activeItem.category_id" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20">
                        <?php foreach ($categories as $cat): ?><option value="<?php echo (int) $cat['id']; ?>"><?php echo s($cat['name']); ?></option><?php endforeach; ?>
                    </select>
                </div>

                <textarea name="description" x-model="activeItem.description" rows="2" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20" placeholder="Descripción"></textarea>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                    <input type="number" step="0.01" name="price" x-model="activeItem.price" required class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20" placeholder="Precio">
                    <input type="number" name="sort_order" x-model="activeItem.sort_order" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20" placeholder="Orden de aparición">
                </div>

                <div>
                    <p class="label-mono text-[10px] text-secondary mb-2">Alérgenos</p>
                    <div class="flex flex-wrap gap-2">
                        <?php foreach ($allergensList as $key => $label): ?>
                            <label class="flex items-center gap-1.5 bg-neutral px-2 py-1 rounded border border-secondary/10 cursor-pointer">
                                <input type="checkbox" name="allergens[]" value="<?php echo s($key); ?>" :checked="(activeItem.allergens || '').split(',').includes('<?php echo s($key); ?>')">
                                <span class="label-mono text-[9px] text-primary"><?php echo s($label); ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>

                <input type="file" name="image" accept=".jpg,.jpeg,.png,.webp" class="block w-full text-sm text-secondary">

                <div class="flex items-center gap-6">
                    <label class="flex items-center gap-2">
                        <input type="checkbox" name="is_active" value="1" :checked="activeItem.is_active == 1">
                        <span class="label-mono text-[10px] text-primary">Visible en menú</span>
                    </label>
                    <label class="flex items-center gap-2">
                        <input type="checkbox" name="is_sold_out" value="1" :checked="activeItem.is_sold_out == 1">
                        <span class="label-mono text-[10px] text-red-700">Agotado</span>
                    </label>
                </div>

                <div class="flex justify-end">
                    <button type="submit" class="px-6 py-2 rounded-md bg-tertiary text-white font-display font-bold text-sm uppercase">Guardar</button>
                </div>
            </form>
        </div>
    </div>

    <div x-show="catModal" style="display:none" class="fixed inset-0 bg-black/60 z-50 flex items-center justify-center backdrop-blur-xs p-4"><div @click.away="catModal=false" class="bg-surface rounded-xl shadow-2xl w-full max-w-md border border-secondary/20 p-6"><h3 class="font-display font-bold text-xl text-primary mb-4" x-text="activeCat.id > 0 ? 'Editar categoría' : 'Nueva categoría'"></h3><form hx-post="router.php?view=horeca_panel&action=save_category" hx-target="#main-content" class="space-y-3"><input type="hidden" name="menu_id" value="<?php echo $selectedMenuId; ?>"><input type="hidden" name="id" :value="activeCat.id"><input type="text" name="name" x-model="activeCat.name" required class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20" placeholder="Nombre"><input type="number" name="sort_order" x-model="activeCat.sort_order" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20" placeholder="Orden"><label class="flex items-center gap-2"><input type="checkbox" name="is_active" value="1" :checked="activeCat.is_active == 1"><span class="label-mono text-[10px] text-primary">Visible</span></label><div class="flex justify-end"><button type="submit" class="px-6 py-2 rounded-md bg-tertiary text-white font-display font-bold text-sm uppercase">Guardar</button></div></form></div></div>

    <div x-show="menuModal" style="display:none" class="fixed inset-0 bg-black/60 z-50 flex items-center justify-center backdrop-blur-xs p-4"><div @click.away="menuModal=false" class="bg-surface rounded-xl shadow-2xl w-full max-w-md border border-secondary/20 p-6"><h3 class="font-display font-bold text-xl text-primary mb-4">Nueva carta</h3><form hx-post="router.php?view=horeca_panel&action=save_menu" hx-target="#main-content" class="space-y-3"><input type="text" name="name" required class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20" placeholder="Nombre de la carta"><input type="text" name="slug" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20" placeholder="Slug opcional"><div class="flex justify-end"><button type="submit" class="px-6 py-2 rounded-md bg-tertiary text-white font-display font-bold text-sm uppercase">Crear carta</button></div></form></div></div>

    <div x-show="publicModal" style="display:none" class="fixed inset-0 bg-black/60 z-50 flex items-center justify-center backdrop-blur-xs p-4"><div @click.away="publicModal=false" class="bg-surface rounded-xl shadow-2xl w-full max-w-md border border-secondary/20 p-6"><div class="flex justify-between items-center mb-4"><h3 class="font-display font-bold text-xl text-primary">Menú público</h3><button @click="publicModal=false" class="text-secondary hover:text-primary"><i data-core-icon="x" class="w-5 h-5"></i></button></div><div class="space-y-4"><div id="horeca-public-qr" data-qr-url="<?php echo s($publicAbsolute); ?>" class="w-56 h-56 rounded-lg border border-secondary/20 bg-white p-2 flex items-center justify-center mx-auto"></div><p class="label-mono text-[10px] text-secondary text-center break-all"><?php echo s($publicAbsolute); ?></p><a href="<?php echo s($publicPath); ?>" target="_blank" class="w-full inline-flex justify-center px-4 py-2 rounded-md bg-tertiary text-white font-display font-bold text-sm uppercase">Abrir menú</a><?php if ($waUrl !== ''): ?><a href="<?php echo s($waUrl); ?>" target="_blank" class="w-full inline-flex justify-center px-4 py-2 rounded-md border border-emerald-500/30 text-emerald-700 font-display font-bold text-sm uppercase">WhatsApp</a><?php endif; ?><button type="button" onclick="if(navigator.share){navigator.share({title:'Carta',url:'<?php echo s($publicAbsolute); ?>'});}else{navigator.clipboard.writeText('<?php echo s($publicAbsolute); ?>');alert('URL copiada');}" class="w-full inline-flex justify-center px-4 py-2 rounded-md border border-secondary/30 text-primary font-display font-bold text-sm uppercase">Compartir</button></div></div></div>
</div>
<script data-fragment-script="horeca-public-qr">(()=>{const mount=document.getElementById('horeca-public-qr');if(!mount)return;const value=String(mount.dataset.qrUrl||'').trim();if(!value)return;const render=()=>{mount.innerHTML='';if(!window.QRCode){mount.innerHTML='<span class="label-mono text-[10px] text-secondary">QR no disponible</span>';return;}new window.QRCode(mount,{text:value,width:208,height:208,colorDark:'#111111',colorLight:'#ffffff',correctLevel:window.QRCode.CorrectLevel.M});};if(window.QRCode){render();return;}const s=document.createElement('script');s.src='<?php echo s(app_path('assets/vendor/qrcodejs/qrcode.min.js?v=1')); ?>';s.onload=render;s.onerror=()=>{mount.innerHTML='<span class="label-mono text-[10px] text-secondary">QR no disponible</span>';};document.head.appendChild(s);})();</script>
