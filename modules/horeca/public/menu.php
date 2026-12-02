<?php
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../../../helpers.php';
require_once __DIR__ . '/../lib/schema.php';

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'GET') {
    http_response_code(405);
    echo 'Metodo HTTP no permitido.';
    exit;
}

horeca_ensure_schema($pdo);

$cartaSlug = strtolower(trim((string) ($_GET['carta'] ?? '')));
if ($cartaSlug === '') {
    $cartaSlug = 'menu-principal';
}

$stmtMenu = $pdo->prepare('SELECT * FROM mod_horeca_menus WHERE slug = ? AND is_active = 1 LIMIT 1');
$stmtMenu->execute([$cartaSlug]);
$menu = $stmtMenu->fetch(PDO::FETCH_ASSOC);
if (!$menu) {
    $menu = $pdo->query('SELECT * FROM mod_horeca_menus WHERE is_active = 1 ORDER BY id ASC LIMIT 1')->fetch(PDO::FETCH_ASSOC);
}
if (!$menu) {
    http_response_code(404);
    echo 'Carta no disponible.';
    exit;
}

$menuId = (int) ($menu['id'] ?? 0);
$categories = [];
$itemsByCat = [];
$stmtC = $pdo->prepare('SELECT * FROM mod_horeca_categories WHERE menu_id = ? AND is_active = 1 ORDER BY sort_order ASC, id ASC');
$stmtC->execute([$menuId]);
while ($row = $stmtC->fetch(PDO::FETCH_ASSOC)) {
    $categories[] = $row;
    $itemsByCat[(int) $row['id']] = [];
}
$stmtI = $pdo->prepare('SELECT * FROM mod_horeca_items WHERE menu_id = ? AND is_active = 1 ORDER BY sort_order ASC, id ASC');
$stmtI->execute([$menuId]);
while ($row = $stmtI->fetch(PDO::FETCH_ASSOC)) {
    $cid = (int) ($row['category_id'] ?? 0);
    if (isset($itemsByCat[$cid])) {
        $itemsByCat[$cid][] = $row;
    }
}

$restaurantName = trim((string) ($menu['restaurant_name'] ?? ''));
if ($restaurantName === '') {
    $restaurantName = trim((string) ($menu['name'] ?? 'Carta'));
}
$accent = (string) ($menu['accent_color'] ?? '#8c6b4a');
if (!preg_match('/^#[0-9a-fA-F]{6}$/', $accent)) {
    $accent = '#8c6b4a';
}
$headerBgImage = trim((string) ($menu['header_bg_image'] ?? ''));
$headerSvgTheme = strtolower(trim((string) ($menu['header_svg_theme'] ?? 'food')));
if (!in_array($headerSvgTheme, ['none', 'food', 'minimal', 'elegant'], true)) {
    $headerSvgTheme = 'food';
}
$showWithTax = (int) ($menu['show_prices_with_tax'] ?? 1) === 1;
$taxRate = (float) ($menu['tax_rate'] ?? 21.00);
$whats = preg_replace('/[^0-9]/', '', (string) ($menu['whatsapp_phone'] ?? '')) ?? '';

$scheme = ((string) ($_SERVER['HTTPS'] ?? '') !== '' && (string) ($_SERVER['HTTPS'] ?? '') !== 'off') ? 'https' : 'http';
$host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
$selfUrl = $scheme . '://' . $host . app_public_url('menu', ['carta' => (string) ($menu['slug'] ?? 'menu-principal')]);
$waUrl = $whats !== '' ? ('https://wa.me/' . rawurlencode($whats) . '?text=' . rawurlencode('Hola, he visto la carta: ' . $selfUrl)) : '';

$allergensLabels = [
  'gluten' => '🌾 Gluten',
  'crustaceos' => '🦐 Crustáceos',
  'huevos' => '🥚 Huevos',
  'pescado' => '🐟 Pescado',
  'cacahuetes' => '🥜 Cacahuetes',
  'soja' => '🫘 Soja',
  'lacteos' => '🥛 Lácteos',
  'frutos_cascara' => '🌰 Frutos secos',
  'apio' => '🥬 Apio',
  'mostaza' => '🌭 Mostaza',
  'sesamo' => '⚪ Sésamo',
  'sulfitos' => '🍷 Sulfitos',
  'altramuces' => '🫘 Altramuces',
  'moluscos' => '🦪 Moluscos',
];

function horeca_price(float $base, bool $withTax, float $taxRate): string {
    $value = $withTax ? ($base * (1 + ($taxRate / 100))) : $base;
    return number_format($value, 2);
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?php echo s($restaurantName); ?> · Carta</title>
  <link rel="stylesheet" href="<?php echo app_path('assets/css/compiled.css'); ?>">
  <style>
    :root { --accent: <?php echo s($accent); ?>; --bg: #f6f7fb; --text:#111827; --muted:#6b7280; }
    body { background: radial-gradient(circle at top right, color-mix(in srgb, var(--accent) 16%, #ffffff), var(--bg) 42%); color: var(--text); }
    .hero { background: linear-gradient(135deg, var(--accent), #0f172a); position: relative; overflow: hidden; min-height: 260px; }
    .hero::before { content: ''; position: absolute; inset: 0; background: rgba(2,6,23,.32); }
    .hero > .inner { position: relative; z-index: 2; padding-top: .6rem; }
    .hero-art { position:absolute; inset:0; z-index:1; pointer-events:none; opacity:.18; }
    .cat-chip { border:1px solid #e5e7eb; background:#fff; }
    .item-card { border:1px solid #e5e7eb; background:#fff; box-shadow:0 10px 30px rgba(2,6,23,.06); }
    .pill { border:1px solid #d1d5db; background:#f9fafb; }
  </style>
</head>
<body>
  <header class="hero text-white px-5 pt-16 md:pt-20 pb-8 rounded-b-[24px] shadow-xl" <?php if ($headerBgImage !== ''): ?>style="background-image: linear-gradient(135deg, color-mix(in srgb, var(--accent) 86%, #000), #0f172a), url('<?php echo s($headerBgImage); ?>'); background-size: cover; background-position: center;"<?php endif; ?>>
    <?php if ($headerSvgTheme !== 'none'): ?>
      <div class="hero-art" aria-hidden="true">
        <?php if ($headerSvgTheme === 'food'): ?>
          <svg viewBox="0 0 1200 300" class="w-full h-full"><g fill="none" stroke="#fff" stroke-width="2"><path d="M90 210c20-40 20-80 0-120"/><path d="M150 90v120"/><circle cx="280" cy="150" r="46"/><path d="M410 200l40-100"/><path d="M520 80v140"/><rect x="650" y="100" width="56" height="96" rx="16"/><path d="M830 120c22 0 40 18 40 40s-18 40-40 40-40-18-40-40 18-40 40-40z"/><path d="M1010 90v130"/></g></svg>
        <?php elseif ($headerSvgTheme === 'minimal'): ?>
          <svg viewBox="0 0 1200 300" class="w-full h-full"><g fill="#fff"><circle cx="80" cy="70" r="2"/><circle cx="160" cy="130" r="2"/><circle cx="240" cy="90" r="2"/><circle cx="320" cy="170" r="2"/><circle cx="400" cy="120" r="2"/><circle cx="480" cy="200" r="2"/><circle cx="560" cy="80" r="2"/><circle cx="640" cy="160" r="2"/><circle cx="720" cy="100" r="2"/><circle cx="800" cy="180" r="2"/><circle cx="880" cy="90" r="2"/><circle cx="960" cy="150" r="2"/><circle cx="1040" cy="110" r="2"/></g></svg>
        <?php else: ?>
          <svg viewBox="0 0 1200 300" class="w-full h-full"><g fill="none" stroke="#fff" stroke-width="1.5" opacity=".8"><path d="M0 200C200 120 300 260 500 180S900 120 1200 190"/><path d="M0 230C220 160 360 280 580 210S960 140 1200 220"/></g></svg>
        <?php endif; ?>
      </div>
    <?php endif; ?>
    <div class="inner max-w-3xl mx-auto">
      <p class="text-xs uppercase tracking-[0.28em] opacity-80">Carta Digital</p>
      <h1 class="text-4xl md:text-5xl font-black mt-2 leading-tight"><?php echo s($restaurantName); ?></h1>
      <p class="text-sm md:text-base opacity-90 mt-2"><?php echo s((string) ($menu['name'] ?? 'Carta')); ?></p>
      <?php if ($showWithTax): ?><p class="text-xs opacity-80 mt-1">IVA incluido (<?php echo number_format($taxRate, 2); ?>%)</p><?php endif; ?>
      <div class="mt-4 flex flex-wrap gap-2">
        <?php if ($waUrl !== ''): ?><a href="<?php echo s($waUrl); ?>" target="_blank" class="pill px-4 py-2 rounded-full text-sm font-semibold text-emerald-700 bg-white">💬 WhatsApp</a><?php endif; ?>
        <button type="button" onclick="if(navigator.share){navigator.share({title:document.title,url:window.location.href});}else{navigator.clipboard.writeText(window.location.href);alert('URL copiada');}" class="pill px-4 py-2 rounded-full text-sm font-semibold text-slate-700 bg-white">🔗 Compartir</button>
      </div>
    </div>
  </header>

  <main class="max-w-4xl mx-auto px-4 py-6 space-y-8">
    <?php if (empty($categories)): ?>
      <div class="item-card rounded-2xl p-6 text-center text-slate-500">No hay platos disponibles por ahora.</div>
    <?php endif; ?>

    <?php foreach ($categories as $cat): ?>
      <?php $catItems = $itemsByCat[(int) $cat['id']] ?? []; if (empty($catItems)) continue; ?>
      <section class="space-y-4">
        <div class="flex items-center justify-between gap-3">
          <h2 class="text-2xl md:text-3xl font-black"><?php echo s((string) $cat['name']); ?></h2>
          <span class="cat-chip px-3 py-1 rounded-full text-xs font-semibold text-slate-600"><?php echo count($catItems); ?> opciones</span>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
          <?php foreach ($catItems as $item): ?>
            <article class="item-card rounded-2xl overflow-hidden">
              <?php if (!empty($item['image_path'])): ?>
                <div class="h-36 w-full bg-cover bg-center" style="background-image:url('<?php echo s(app_path(ltrim((string) $item['image_path'], '/'))); ?>');"></div>
              <?php endif; ?>
              <div class="p-4 md:p-5 space-y-3">
                <div class="flex items-start justify-between gap-3">
                  <h3 class="text-xl font-bold leading-tight"><?php echo s((string) $item['name']); ?></h3>
                  <span class="text-xl md:text-2xl font-black" style="color:var(--accent)"><?php echo horeca_price((float) $item['price'], $showWithTax, $taxRate); ?> €</span>
                </div>
                <?php if (!empty($item['description'])): ?><p class="text-sm md:text-base text-slate-600"><?php echo s((string) $item['description']); ?></p><?php endif; ?>

                <?php if ((int) ($item['is_sold_out'] ?? 0) === 1): ?>
                  <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-red-50 text-red-700 text-xs font-bold border border-red-200">⛔ Agotado</div>
                <?php endif; ?>

                <?php if (!empty($item['allergens'])): ?>
                  <div class="flex flex-wrap gap-2 pt-1">
                    <?php foreach (explode(',', (string) $item['allergens']) as $a): $k = trim($a); if ($k === '') continue; $label = $allergensLabels[$k] ?? ('⚠️ ' . $k); ?>
                      <span class="px-2 py-1 rounded-full text-[11px] md:text-xs font-semibold bg-amber-50 text-amber-800 border border-amber-200"><?php echo s($label); ?></span>
                    <?php endforeach; ?>
                  </div>
                <?php endif; ?>
              </div>
            </article>
          <?php endforeach; ?>
        </div>
      </section>
    <?php endforeach; ?>
  </main>
</body>
</html>
