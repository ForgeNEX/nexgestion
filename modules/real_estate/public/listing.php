<?php

$__publicRequestMethod = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if ($__publicRequestMethod !== 'GET') {
    http_response_code(405);
    exit('Method Not Allowed');
}
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../../../helpers.php';
require_once __DIR__ . '/../lib.php';

re_ensure_schema($pdo);

$filterType = trim((string) ($_GET['t'] ?? ''));
$filterTx = trim((string) ($_GET['tx'] ?? ''));
$filterCity = trim((string) ($_GET['city'] ?? ''));
$search = trim((string) ($_GET['q'] ?? ''));
$slug = trim((string) ($_GET['slug'] ?? ''));

$detailProperty = null;
$properties = [];
$related = [];
$cities = [];
$featuredProperties = [];
$catalogUrl = app_public_url('inmuebles');
$detailUrl = static fn(string $slugValue): string => app_public_url('inmuebles', ['slug' => $slugValue]);
$catalogStats = [
    'total' => 0,
    'cities' => 0,
    'featured' => 0,
    'price_from' => null,
];

if ($slug !== '') {
    try {
        $stmt = $pdo->prepare("
            SELECT
                p.*,
                (
                    SELECT image_path
                    FROM mod_re_images
                    WHERE property_id = p.id AND media_kind = 'photo' AND is_public = 1
                    ORDER BY is_main DESC, sort_order ASC, id ASC
                    LIMIT 1
                ) AS main_image
            FROM mod_re_properties p
            WHERE p.slug = ? AND p.visibility_state = 'public' AND p.status IN ('available', 'reserved')
            LIMIT 1
        ");
        $stmt->execute([$slug]);
            $detailProperty = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;

        if ($detailProperty) {
            $detailProperty['title'] = re_get_public_title($detailProperty);
            $stmtImages = $pdo->prepare("SELECT image_path FROM mod_re_images WHERE property_id = ? AND media_kind = 'photo' AND is_public = 1 ORDER BY is_main DESC, sort_order ASC, id ASC");
            $stmtImages->execute([(int) $detailProperty['id']]);
            $detailProperty['images'] = $stmtImages->fetchAll(PDO::FETCH_COLUMN);
            $stmtMedia = $pdo->prepare("SELECT image_path, media_kind, label FROM mod_re_images WHERE property_id = ? AND is_public = 1 AND media_kind IN ('video', 'tour360', 'plan') ORDER BY sort_order ASC, id ASC");
            $stmtMedia->execute([(int) $detailProperty['id']]);
            $detailProperty['media'] = $stmtMedia->fetchAll(PDO::FETCH_ASSOC);
            $detailProperty['features'] = re_decode_features((string) ($detailProperty['features_json'] ?? ''));

            $filters = [
                'q' => '',
                'transaction_type' => (string) $detailProperty['transaction_type'],
                'status' => '',
                'property_type' => (string) $detailProperty['property_type'],
                'visibility_state' => '',
                'city' => (string) $detailProperty['city'],
                'agent_user_id' => 0,
                'featured_only' => 0,
                'exclusive_only' => 0,
            ];
            $related = array_filter(re_fetch_properties($pdo, $filters, [
                'public_only' => true,
                'order_by' => 'p.is_featured DESC, p.updated_at DESC, p.id DESC',
                'limit' => 3,
            ]), static fn(array $row): bool => (int) $row['id'] !== (int) $detailProperty['id']);
        }
    } catch (Throwable $e) {
        $detailProperty = null;
    }

if (!$detailProperty) {
        http_response_code(404);
    }
} else {
    $filters = [
        'q' => $search,
        'transaction_type' => $filterTx,
        'status' => '',
        'property_type' => $filterType,
        'visibility_state' => '',
        'city' => $filterCity,
        'agent_user_id' => 0,
        'featured_only' => 0,
        'exclusive_only' => 0,
    ];

    try {
        $properties = re_fetch_properties($pdo, $filters, [
            'public_only' => true,
            'order_by' => 'p.is_featured DESC, p.updated_at DESC, p.id DESC',
            'limit' => 60,
        ]);
        $properties = array_map(static function (array $property): array {
            $property['title'] = re_get_public_title($property);
            return $property;
        }, $properties);
        $stmtCities = $pdo->query("SELECT DISTINCT city FROM mod_re_properties WHERE visibility_state = 'public' AND status IN ('available', 'reserved') AND city IS NOT NULL AND city <> '' ORDER BY city ASC");
        $cities = $stmtCities ? $stmtCities->fetchAll(PDO::FETCH_COLUMN) : [];
        $featuredProperties = array_values(array_filter($properties, static fn(array $row): bool => !empty($row['is_featured'])));
        $catalogStats['total'] = count($properties);
        $catalogStats['cities'] = count($cities);
        $catalogStats['featured'] = count($featuredProperties);
        if (!empty($properties)) {
            $prices = array_map(static fn(array $row): float => (float) ($row['price'] ?? 0), array_filter($properties, static fn(array $row): bool => empty($row['price_on_request']) && (float) ($row['price'] ?? 0) > 0));
            $prices = array_values(array_filter($prices, static fn(float $value): bool => $value > 0));
            $catalogStats['price_from'] = !empty($prices) ? min($prices) : null;
        }
    } catch (Throwable $e) {
        die('Error al cargar el catálogo de inmuebles.');
    }
}

$publicMapLat = null;
$publicMapLng = null;
if ($detailProperty && is_numeric($detailProperty['latitude'] ?? null) && is_numeric($detailProperty['longitude'] ?? null)) {
    $publicMapLat = !empty($detailProperty['show_exact_location']) ? (float) $detailProperty['latitude'] : round((float) $detailProperty['latitude'], 2);
    $publicMapLng = !empty($detailProperty['show_exact_location']) ? (float) $detailProperty['longitude'] : round((float) $detailProperty['longitude'], 2);
}
?>
<!DOCTYPE html>
<html lang="es" class="scroll-smooth">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo s($detailProperty ? (string) $detailProperty['title'] : 'Inmuebles disponibles'); ?></title>
    <link rel="stylesheet" href="<?php echo app_path('assets/css/compiled.css'); ?>">
    <link rel="stylesheet" href="<?php echo app_path('assets/vendor/fontawesome/css/all.min.css?v=1'); ?>">
    <script defer src="<?php echo app_path('assets/vendor/alpine/alpine.min.js?v=1'); ?>"></script>
    <script src="<?php echo app_path('assets/js/core-asset-loader.js?v=1'); ?>"></script>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Cinzel:wght@400;500;600;700;800&family=Josefin+Sans:wght@300;400;500;600;700&display=swap');
        :root {
            --bg: #f0f7f5;
            --paper: rgba(255,255,255,.88);
            --ink: #133b3b;
            --muted: #678384;
            --line: rgba(19,59,59,.12);
            --brand: #0f766e;
            --brand-2: #0369a1;
            --brand-3: #b45309;
            --dark: #111b35;
            --shadow: 0 24px 60px rgba(15, 37, 43, .12);
        }
        body {
            font-family: 'Josefin Sans', 'Segoe UI', sans-serif;
            background:
                radial-gradient(circle at top left, rgba(20,184,166,.10), transparent 28%),
                radial-gradient(circle at top right, rgba(3,105,161,.08), transparent 24%),
                linear-gradient(180deg, #f8fffe 0%, #f0f7f5 100%);
            color: var(--ink);
        }
        h1, h2, h3, .font-editorial { font-family: 'Cinzel', Georgia, serif; }
        .shell-card {
            background: var(--paper);
            border: 1px solid var(--line);
            box-shadow: var(--shadow);
            backdrop-filter: blur(18px);
        }
        .hero-panel {
            position: relative;
            overflow: hidden;
            border-radius: 2rem;
            background:
                linear-gradient(135deg, rgba(9,74,79,.96), rgba(19,167,160,.84)),
                radial-gradient(circle at top right, rgba(255,255,255,.18), transparent 34%);
            color: #f6fffe;
        }
        .hero-panel::after {
            content: "";
            position: absolute;
            inset: 0;
            background:
                linear-gradient(90deg, rgba(8,24,27,.30), rgba(8,24,27,.08)),
                radial-gradient(circle at right top, rgba(255,255,255,.18), transparent 24%);
            pointer-events: none;
        }
        .hero-content { position: relative; z-index: 1; }
        .metric-card {
            border-radius: 1.25rem;
            border: 1px solid rgba(255,255,255,.18);
            background: rgba(255,255,255,.10);
            padding: 1rem 1.1rem;
            backdrop-filter: blur(12px);
        }
        .metric-card strong {
            display: block;
            font-family: 'Cinzel', Georgia, serif;
            font-size: 1.55rem;
            margin-top: .35rem;
        }
        .filter-shell {
            display: grid;
            grid-template-columns: 1fr;
            gap: 1rem;
        }
        .pill {
            display: inline-flex;
            align-items: center;
            gap: .45rem;
            border-radius: 999px;
            padding: .45rem .8rem;
            font-size: .72rem;
            font-weight: 700;
            letter-spacing: .08em;
            text-transform: uppercase;
        }
        .pill-soft {
            background: rgba(15,118,110,.08);
            color: var(--brand);
            border: 1px solid rgba(15,118,110,.12);
        }
        .pill-dark {
            background: rgba(15, 23, 42, .82);
            color: #fff;
        }
        .featured-rail {
            display: grid;
            grid-template-columns: repeat(1, minmax(0, 1fr));
            gap: 1rem;
        }
        .featured-card {
            position: relative;
            overflow: hidden;
            min-height: 250px;
            border-radius: 1.75rem;
            background: #dbe7e7;
            border: 1px solid rgba(19,59,59,.10);
        }
        .featured-card::after {
            content: "";
            position: absolute;
            inset: 0;
            background: linear-gradient(180deg, rgba(10,22,28,.06), rgba(10,22,28,.82));
        }
        .featured-card__content {
            position: absolute;
            inset: auto 0 0 0;
            z-index: 1;
            padding: 1.5rem;
            color: #f8fffe;
        }
        .property-card {
            transition: transform .35s ease, box-shadow .35s ease, border-color .35s ease;
        }
        .property-card:hover {
            transform: translateY(-6px);
            box-shadow: 0 30px 75px rgba(15, 37, 43, .15);
            border-color: rgba(15,118,110,.18);
        }
        .property-meta-box {
            background: linear-gradient(180deg, rgba(240,247,247,.85), rgba(234,243,243,.92));
            border: 1px solid rgba(19,59,59,.08);
        }
        .detail-cta {
            background: linear-gradient(180deg, rgba(15, 23, 42, .98), rgba(18, 55, 56, .92));
        }
        .detail-facts {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 1rem;
        }
        @media (min-width: 1024px) {
            .filter-shell {
                grid-template-columns: minmax(0, 1.35fr) minmax(320px, .65fr);
            }
            .featured-rail {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }
    </style>
</head>
<body class="antialiased">
    <header class="px-5 md:px-6 pt-6 md:pt-8 pb-6">
        <div class="max-w-7xl mx-auto">
            <section class="hero-panel p-6 md:p-8 xl:p-10">
                <div class="hero-content space-y-8">
                    <div class="flex flex-col xl:flex-row xl:items-start xl:justify-between gap-6">
                        <div class="max-w-5xl">
                            <a href="<?php echo s($catalogUrl); ?>" class="label-mono text-[11px] uppercase tracking-[0.24em] text-white/72">Catálogo inmobiliario</a>
                            <h1 class="font-editorial text-[clamp(3rem,8vw,5.8rem)] leading-[0.92] font-bold mt-4">
                                <?php echo $detailProperty ? s((string) $detailProperty['title']) : 'Propiedades seleccionadas para vender y alquilar mejor'; ?>
                            </h1>
                            <p class="text-white/82 mt-5 max-w-3xl text-lg md:text-xl leading-8">
                                <?php echo $detailProperty ? s((string) ($detailProperty['city'] ?: 'Ubicación no especificada')) : 'Cartera pública con inmuebles geolocalizados, narrativa clara y fichas pensadas para convertir interés en contacto comercial.'; ?>
                            </p>
                        </div>
                        <?php if ($detailProperty): ?>
                            <a href="<?php echo s($catalogUrl); ?>" class="px-5 py-3 rounded-full border border-white/20 bg-white/10 text-white font-semibold hover:bg-white hover:text-slate-900 transition-colors">Volver al catálogo</a>
                        <?php endif; ?>
                    </div>

                    <?php if (!$detailProperty): ?>
                        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
                            <article class="metric-card">
                                <p class="label-mono text-[10px] text-white/66">Disponibles</p>
                                <strong><?php echo (int) $catalogStats['total']; ?></strong>
                            </article>
                            <article class="metric-card">
                                <p class="label-mono text-[10px] text-white/66">Ciudades</p>
                                <strong><?php echo (int) $catalogStats['cities']; ?></strong>
                            </article>
                            <article class="metric-card">
                                <p class="label-mono text-[10px] text-white/66">Destacadas</p>
                                <strong><?php echo (int) $catalogStats['featured']; ?></strong>
                            </article>
                            <article class="metric-card">
                                <p class="label-mono text-[10px] text-white/66">Desde</p>
                                <strong><?php echo $catalogStats['price_from'] !== null ? number_format((float) $catalogStats['price_from'], 0, ',', '.') . ' €' : 'Consultar'; ?></strong>
                            </article>
                        </div>
                    <?php else: ?>
                        <div class="flex flex-wrap gap-2">
                            <span class="pill pill-soft" style="background:rgba(255,255,255,.12);border-color:rgba(255,255,255,.18);color:#fff;"><?php echo s(re_get_transaction_type_label((string) $detailProperty['transaction_type'])); ?></span>
                            <span class="pill pill-soft" style="background:rgba(255,255,255,.12);border-color:rgba(255,255,255,.18);color:#fff;"><?php echo s(re_get_status_label((string) $detailProperty['status'])); ?></span>
                            <?php if (!empty($detailProperty['is_exclusive'])): ?><span class="pill pill-soft" style="background:rgba(255,255,255,.12);border-color:rgba(255,255,255,.18);color:#fff;">Exclusiva</span><?php endif; ?>
                            <span class="pill pill-soft" style="background:rgba(255,255,255,.12);border-color:rgba(255,255,255,.18);color:#fff;">Ref. <?php echo s((string) ($detailProperty['ref_code'] ?: 'S/N')); ?></span>
                        </div>
                    <?php endif; ?>
                </div>
            </section>
        </div>
    </header>

    <?php if ($detailProperty): ?>
        <main class="max-w-7xl mx-auto px-6 pb-16 space-y-10">
            <section class="grid grid-cols-1 xl:grid-cols-[minmax(0,1fr)_360px] gap-8">
                <div class="space-y-6">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <?php
                        $images = $detailProperty['images'] ?? [];
                        if (empty($images) && !empty($detailProperty['main_image'])) {
                            $images = [(string) $detailProperty['main_image']];
                        }
                        ?>
                        <?php if (empty($images)): ?>
                            <div class="md:col-span-2 h-[440px] rounded-[30px] border border-slate-200 bg-white flex items-center justify-center text-slate-400 text-5xl">
                                <i class="fa-regular fa-image"></i>
                            </div>
                        <?php else: ?>
                            <?php foreach ($images as $index => $imagePath): ?>
                                <div class="<?php echo $index === 0 ? 'md:col-span-2 h-[440px]' : 'h-[230px]'; ?> rounded-[30px] overflow-hidden border border-slate-200 bg-white">
                                    <img src="../../../<?php echo s((string) $imagePath); ?>" alt="<?php echo s((string) $detailProperty['title']); ?>" class="w-full h-full object-cover">
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                    <?php if (!empty($detailProperty['media'])): ?>
                        <section class="shell-card rounded-[30px] p-6 space-y-4">
                            <div>
                                <p class="label-mono text-[11px] uppercase tracking-[0.22em] text-slate-500">Recursos</p>
                                <h2 class="font-editorial text-3xl font-bold text-slate-900">Vídeos, tours y planos</h2>
                            </div>
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                <?php foreach ($detailProperty['media'] as $media): ?>
                                    <?php $mediaUrl = '../../../' . ltrim((string) $media['image_path'], '/'); ?>
                                    <?php if (in_array((string) $media['media_kind'], ['video', 'tour360'], true)): ?>
                                        <div class="rounded-2xl overflow-hidden border border-slate-200 bg-slate-50"><video controls preload="metadata" class="w-full aspect-video object-cover"><source src="<?php echo s($mediaUrl); ?>"></video><p class="px-4 py-3 text-sm font-semibold text-slate-700"><?php echo s((string) ($media['label'] ?: re_media_kind_options()[(string) $media['media_kind']])); ?></p></div>
                                    <?php else: ?>
                                        <a href="<?php echo s($mediaUrl); ?>" target="_blank" rel="noopener" class="rounded-2xl border border-slate-200 bg-slate-50 p-4 hover:border-teal-400 transition-colors"><p class="font-semibold text-slate-900"><?php echo s((string) ($media['label'] ?: 'Ver plano')); ?></p><p class="text-sm text-slate-500 mt-1">Abrir recurso</p></a>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </div>
                        </section>
                    <?php endif; ?>

                    <section class="shell-card rounded-[30px] p-8 space-y-6">
                        <div class="flex flex-wrap gap-2">
                            <span class="pill pill-dark"><?php echo s(re_get_transaction_type_label((string) $detailProperty['transaction_type'])); ?></span>
                            <span class="pill pill-soft"><?php echo s(re_get_status_label((string) $detailProperty['status'])); ?></span>
                            <?php if (!empty($detailProperty['is_exclusive'])): ?><span class="pill pill-soft" style="color:var(--brand-3);border-color:rgba(180,83,9,.16);background:rgba(180,83,9,.08);">Exclusiva</span><?php endif; ?>
                        </div>
                        <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
                            <div class="property-meta-box rounded-2xl p-4"><p class="text-xs text-slate-500">Precio</p><p class="font-editorial text-3xl font-bold text-slate-900"><?php echo s(re_get_price_label($detailProperty)); ?></p></div>
                            <div class="property-meta-box rounded-2xl p-4"><p class="text-xs text-slate-500">m²</p><p class="font-editorial text-3xl font-bold text-slate-900"><?php echo (int) ($detailProperty['surface_area'] ?? 0); ?></p></div>
                            <div class="property-meta-box rounded-2xl p-4"><p class="text-xs text-slate-500">Habitaciones</p><p class="font-editorial text-3xl font-bold text-slate-900"><?php echo (int) ($detailProperty['bedrooms'] ?? 0); ?></p></div>
                            <div class="property-meta-box rounded-2xl p-4"><p class="text-xs text-slate-500">Baños</p><p class="font-editorial text-3xl font-bold text-slate-900"><?php echo (int) ($detailProperty['bathrooms'] ?? 0); ?></p></div>
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <div>
                                <p class="label-mono text-[11px] uppercase tracking-[0.22em] text-slate-500 mb-3">Descripción</p>
                                <div class="prose prose-slate max-w-none text-slate-700 leading-7">
                                    <?php echo nl2br(s(re_get_public_description($detailProperty) ?: 'Sin descripción pública todavía.')); ?>
                                </div>
                            </div>
                            <div class="space-y-3">
                                <p class="label-mono text-[11px] uppercase tracking-[0.22em] text-slate-500">Ficha rápida</p>
                                <div class="detail-facts text-sm text-slate-700">
                                    <div class="rounded-2xl border border-slate-200 px-4 py-4"><p class="text-xs text-slate-500">Tipo</p><strong class="block mt-2"><?php echo s(re_get_property_type_label((string) $detailProperty['property_type'])); ?></strong></div>
                                    <div class="rounded-2xl border border-slate-200 px-4 py-4"><p class="text-xs text-slate-500">Ubicación</p><strong class="block mt-2"><?php echo s(implode(' · ', array_filter([(string) ($detailProperty['city'] ?? ''), (string) ($detailProperty['zone_label'] ?? ''), (string) ($detailProperty['neighborhood'] ?? '')])) ?: 'Sin especificar'); ?></strong></div>
                                    <div class="rounded-2xl border border-slate-200 px-4 py-4"><p class="text-xs text-slate-500">Ascensor</p><strong class="block mt-2"><?php echo !empty($detailProperty['has_elevator']) ? 'Sí' : 'No'; ?></strong></div>
                                    <div class="rounded-2xl border border-slate-200 px-4 py-4"><p class="text-xs text-slate-500">Terraza</p><strong class="block mt-2"><?php echo !empty($detailProperty['has_terrace']) ? 'Sí' : 'No'; ?></strong></div>
                                    <div class="rounded-2xl border border-slate-200 px-4 py-4"><p class="text-xs text-slate-500">Parking</p><strong class="block mt-2"><?php echo !empty($detailProperty['has_parking']) ? 'Sí' : 'No'; ?></strong></div>
                                    <div class="rounded-2xl border border-slate-200 px-4 py-4"><p class="text-xs text-slate-500">Energía</p><strong class="block mt-2"><?php echo s((string) ($detailProperty['energy_rating'] ?: 'Sin indicar')); ?></strong></div>
                                    <?php if ((int) ($detailProperty['toilets'] ?? 0) > 0): ?><div class="rounded-2xl border border-slate-200 px-4 py-4"><p class="text-xs text-slate-500">Aseos</p><strong class="block mt-2"><?php echo (int) $detailProperty['toilets']; ?></strong></div><?php endif; ?>
                                    <?php if ((int) ($detailProperty['balconies'] ?? 0) > 0): ?><div class="rounded-2xl border border-slate-200 px-4 py-4"><p class="text-xs text-slate-500">Balcones</p><strong class="block mt-2"><?php echo (int) $detailProperty['balconies']; ?></strong></div><?php endif; ?>
                                    <?php if ((int) ($detailProperty['terrace_count'] ?? 0) > 0): ?><div class="rounded-2xl border border-slate-200 px-4 py-4"><p class="text-xs text-slate-500">Terrazas</p><strong class="block mt-2"><?php echo (int) $detailProperty['terrace_count']; ?></strong></div><?php endif; ?>
                                    <?php if (!empty($detailProperty['usable_area'])): ?><div class="rounded-2xl border border-slate-200 px-4 py-4"><p class="text-xs text-slate-500">Superficie útil</p><strong class="block mt-2"><?php echo (int) $detailProperty['usable_area']; ?> m²</strong></div><?php endif; ?>
                                    <?php if (!empty($detailProperty['built_area']) || !empty($detailProperty['surface_area'])): ?><div class="rounded-2xl border border-slate-200 px-4 py-4"><p class="text-xs text-slate-500">Superficie construida</p><strong class="block mt-2"><?php echo (int) ($detailProperty['built_area'] ?: $detailProperty['surface_area']); ?> m²</strong></div><?php endif; ?>
                                    <?php if (!empty($detailProperty['orientation'])): ?><div class="rounded-2xl border border-slate-200 px-4 py-4"><p class="text-xs text-slate-500">Orientación</p><strong class="block mt-2"><?php echo s((string) $detailProperty['orientation']); ?></strong></div><?php endif; ?>
                                    <?php if (!empty($detailProperty['community_fee']) && !empty($detailProperty['community_fee_public'])): ?><div class="rounded-2xl border border-slate-200 px-4 py-4"><p class="text-xs text-slate-500">Comunidad</p><strong class="block mt-2"><?php echo number_format((float) $detailProperty['community_fee'], 2, ',', '.'); ?> € / mes</strong></div><?php endif; ?>
                                    <?php if (!empty($detailProperty['ibi_fee']) && !empty($detailProperty['ibi_fee_public'])): ?><div class="rounded-2xl border border-slate-200 px-4 py-4"><p class="text-xs text-slate-500">IBI</p><strong class="block mt-2"><?php echo number_format((float) $detailProperty['ibi_fee'], 2, ',', '.'); ?> € / año</strong></div><?php endif; ?>
                                </div>
                                <?php $publicFeatures = array_map(static fn($key) => re_get_feature_options()[$key] ?? $key, $detailProperty['features'] ?? []); ?>
                                <?php if (!empty($publicFeatures)): ?>
                                    <div class="mt-5"><p class="text-xs text-slate-500 mb-2">Equipamiento</p><div class="flex flex-wrap gap-2"><?php foreach ($publicFeatures as $feature): ?><span class="pill pill-soft"><?php echo s((string) $feature); ?></span><?php endforeach; ?></div></div>
                                <?php endif; ?>
                                <?php if (!empty($detailProperty['energy_consumption_value']) || !empty($detailProperty['energy_emissions_value'])): ?>
                                    <div class="mt-5 grid grid-cols-1 md:grid-cols-2 gap-3 text-sm text-slate-600">
                                        <?php if (!empty($detailProperty['energy_consumption_value'])): ?><p>Consumo: <strong><?php echo number_format((float) $detailProperty['energy_consumption_value'], 2, ',', '.'); ?> kWh/m² año</strong></p><?php endif; ?>
                                        <?php if (!empty($detailProperty['energy_emissions_value'])): ?><p>Emisiones: <strong><?php echo number_format((float) $detailProperty['energy_emissions_value'], 2, ',', '.'); ?> Kg CO₂/m² año</strong></p><?php endif; ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </section>

                    <?php if ($publicMapLat !== null && $publicMapLng !== null): ?>
                        <section class="shell-card rounded-[30px] p-6 space-y-4">
                            <div>
                                <p class="label-mono text-[11px] uppercase tracking-[0.22em] text-slate-500">Mapa</p>
                                <h2 class="font-editorial text-3xl font-bold text-slate-900"><?php echo !empty($detailProperty['show_exact_location']) ? 'Ubicación exacta' : 'Ubicación aproximada'; ?></h2>
                            </div>
                            <div id="re-public-map" data-lat="<?php echo s((string) $publicMapLat); ?>" data-lng="<?php echo s((string) $publicMapLng); ?>" class="h-[360px] rounded-[22px] overflow-hidden border border-slate-200"></div>
                        </section>
                    <?php endif; ?>
                </div>

                <aside class="space-y-6">
                    <section class="detail-cta text-white rounded-[30px] p-7">
                        <p class="label-mono text-[11px] uppercase tracking-[0.22em] text-white/60">Interés en este inmueble</p>
                        <h2 class="font-editorial text-3xl font-bold mt-3">Solicita información</h2>
                        <p class="text-white/70 mt-3">Referencia <?php echo s((string) ($detailProperty['ref_code'] ?: 'S/N')); ?>. Preparado para atención comercial rápida con foco en visita y cierre.</p>
                        <div class="mt-6 space-y-3">
                            <a href="mailto:info@tuagencia.com?subject=Interés en <?php echo rawurlencode((string) $detailProperty['title']); ?>" class="block w-full py-3 text-center bg-white text-slate-900 rounded-xl font-bold text-sm hover:bg-emerald-50 transition-colors">Solicitar por email</a>
                            <a href="tel:+34000000000" class="block w-full py-3 text-center border border-white/20 text-white rounded-xl font-bold text-sm hover:bg-white/10 transition-colors">Llamar ahora</a>
                        </div>
                        <div class="mt-6 grid grid-cols-2 gap-3">
                            <div class="rounded-2xl border border-white/10 bg-white/5 px-4 py-4">
                                <p class="text-xs text-white/60">Precio</p>
                                <p class="font-editorial text-2xl mt-2"><?php echo s(re_get_price_label($detailProperty)); ?></p>
                            </div>
                            <div class="rounded-2xl border border-white/10 bg-white/5 px-4 py-4">
                                <p class="text-xs text-white/60">Zona</p>
                                <p class="font-semibold mt-2"><?php echo s((string) ($detailProperty['zone_label'] ?: $detailProperty['city'] ?: 'Sin zona')); ?></p>
                            </div>
                        </div>
                    </section>

                    <?php if (!empty($related)): ?>
                        <section class="shell-card rounded-[30px] p-6 space-y-4">
                            <div>
                                <p class="label-mono text-[11px] uppercase tracking-[0.22em] text-slate-500">Siguiente paso</p>
                                <h2 class="font-editorial text-2xl font-bold text-slate-900">Inmuebles relacionados</h2>
                            </div>
                            <div class="space-y-3">
                                <?php foreach ($related as $item): ?>
                                    <a href="<?php echo s($detailUrl((string) $item['slug'])); ?>" class="block rounded-2xl border border-slate-200 p-4 hover:border-slate-400 transition-colors">
                                        <p class="font-bold text-slate-900"><?php echo s((string) $item['title']); ?></p>
                                        <p class="text-sm text-slate-500 mt-1"><?php echo s((string) ($item['city'] ?: 'Sin ciudad')); ?> · <?php echo s(re_get_price_label($item)); ?></p>
                                    </a>
                                <?php endforeach; ?>
                            </div>
                        </section>
                    <?php endif; ?>
                </aside>
            </section>
        </main>
    <?php else: ?>
        <main class="max-w-7xl mx-auto px-6 pb-16 space-y-10">
            <section class="filter-shell">
                <form method="get" class="shell-card rounded-[30px] p-6 lg:p-7 space-y-5">
                    <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-3">
                        <label class="space-y-1 xl:col-span-2">
                            <span class="label-mono text-[11px] uppercase tracking-[0.2em] text-slate-500">Buscar</span>
                            <input type="text" name="q" value="<?php echo s($search); ?>" class="w-full bg-slate-50 px-4 py-3 rounded-2xl border border-slate-200 text-sm focus:border-slate-400 outline-hidden" placeholder="Título, zona, referencia...">
                        </label>
                        <label class="space-y-1">
                            <span class="label-mono text-[11px] uppercase tracking-[0.2em] text-slate-500">Operación</span>
                            <select name="tx" class="w-full bg-slate-50 px-4 py-3 rounded-2xl border border-slate-200 text-sm focus:border-slate-400 outline-hidden">
                                <option value="">Todas</option>
                                <?php foreach (re_get_transaction_type_options() as $key => $label): ?>
                                    <option value="<?php echo s($key); ?>" <?php echo $filterTx === $key ? 'selected' : ''; ?>><?php echo s($label); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <label class="space-y-1">
                            <span class="label-mono text-[11px] uppercase tracking-[0.2em] text-slate-500">Tipo</span>
                            <select name="t" class="w-full bg-slate-50 px-4 py-3 rounded-2xl border border-slate-200 text-sm focus:border-slate-400 outline-hidden">
                                <option value="">Todos</option>
                                <?php foreach (re_get_property_type_options() as $key => $label): ?>
                                    <option value="<?php echo s($key); ?>" <?php echo $filterType === $key ? 'selected' : ''; ?>><?php echo s($label); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <label class="space-y-1">
                            <span class="label-mono text-[11px] uppercase tracking-[0.2em] text-slate-500">Ciudad</span>
                            <select name="city" class="w-full bg-slate-50 px-4 py-3 rounded-2xl border border-slate-200 text-sm focus:border-slate-400 outline-hidden">
                                <option value="">Todas</option>
                                <?php foreach ($cities as $city): ?>
                                    <option value="<?php echo s((string) $city); ?>" <?php echo $filterCity === (string) $city ? 'selected' : ''; ?>><?php echo s((string) $city); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                    </div>
                    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 border-t border-slate-100 pt-4">
                        <p class="text-sm text-slate-500">Filtra por ciudad, operación o referencia para localizar inmuebles listos para visita.</p>
                        <div class="flex flex-wrap justify-end gap-3">
                            <a href="<?php echo s($catalogUrl); ?>" class="px-5 py-3 rounded-full border border-slate-300 text-slate-700 font-semibold hover:border-slate-500 transition-colors">Limpiar</a>
                            <button type="submit" class="px-6 py-3 rounded-full bg-slate-900 text-white font-semibold hover:bg-teal-700 transition-colors">Buscar inmuebles</button>
                        </div>
                    </div>
                </form>

                <aside class="shell-card rounded-[30px] p-6 lg:p-7 bg-[linear-gradient(135deg,rgba(3,105,161,.96),rgba(15,118,110,.85))] text-white">
                    <p class="label-mono text-[11px] uppercase tracking-[0.22em] text-white/72">Selección curada</p>
                    <h2 class="font-editorial text-3xl leading-tight font-bold mt-3">Catálogo pensado para decisión rápida</h2>
                    <p class="text-white/80 text-base mt-4 leading-7">Presentación limpia, lectura inmediata y acceso directo a la ficha comercial para impulsar contacto, visita y cierre.</p>
                    <div class="mt-6 flex flex-wrap gap-2">
                        <span class="pill" style="background:rgba(255,255,255,.12);color:#fff;border:1px solid rgba(255,255,255,.18);"><?php echo (int) $catalogStats['total']; ?> activos</span>
                        <span class="pill" style="background:rgba(255,255,255,.12);color:#fff;border:1px solid rgba(255,255,255,.18);"><?php echo (int) $catalogStats['cities']; ?> ciudades</span>
                        <span class="pill" style="background:rgba(255,255,255,.12);color:#fff;border:1px solid rgba(255,255,255,.18);"><?php echo (int) $catalogStats['featured']; ?> destacados</span>
                    </div>
                </aside>
            </section>

            <?php if (!empty($featuredProperties)): ?>
                <section class="space-y-5">
                    <div class="flex items-end justify-between gap-4">
                        <div>
                            <p class="label-mono text-[11px] uppercase tracking-[0.22em] text-slate-500">Escaparate</p>
                            <h2 class="font-editorial text-3xl md:text-4xl font-bold text-slate-900 mt-2">Propiedades destacadas</h2>
                        </div>
                        <span class="pill pill-soft"><?php echo count($featuredProperties); ?> seleccionadas</span>
                    </div>
                    <div class="featured-rail">
                        <?php foreach (array_slice($featuredProperties, 0, 2) as $property): ?>
                            <article class="featured-card">
                                <?php if (!empty($property['main_image'])): ?>
                                    <img src="../../../<?php echo s((string) $property['main_image']); ?>" alt="<?php echo s((string) $property['title']); ?>" class="absolute inset-0 w-full h-full object-cover">
                                <?php endif; ?>
                                <div class="featured-card__content">
                                    <div class="flex flex-wrap gap-2 mb-4">
                                        <span class="pill" style="background:rgba(255,255,255,.14);color:#fff;border:1px solid rgba(255,255,255,.18);"><?php echo s(re_get_transaction_type_label((string) $property['transaction_type'])); ?></span>
                                        <?php if (!empty($property['zone_label'])): ?><span class="pill" style="background:rgba(255,255,255,.14);color:#fff;border:1px solid rgba(255,255,255,.18);"><?php echo s((string) $property['zone_label']); ?></span><?php endif; ?>
                                    </div>
                                    <h3 class="font-editorial text-3xl font-bold"><?php echo s((string) $property['title']); ?></h3>
                                    <p class="text-white/78 mt-3 max-w-xl"><?php echo s((string) (implode(' · ', array_filter([(string) ($property['city'] ?? ''), (string) ($property['neighborhood'] ?? '')])) ?: 'Ubicación no especificada')); ?></p>
                                    <div class="mt-5 flex items-center justify-between gap-4">
                                        <p class="font-editorial text-3xl"><?php echo s(re_get_price_label($property)); ?></p>
                                        <a href="<?php echo s($detailUrl((string) $property['slug'])); ?>" class="px-5 py-3 rounded-full bg-white text-slate-900 font-semibold hover:bg-emerald-50 transition-colors">Ver ficha</a>
                                    </div>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                </section>
            <?php endif; ?>

            <?php if (empty($properties)): ?>
                <div class="text-center py-20 shell-card rounded-[30px]">
                    <div class="w-20 h-20 bg-slate-50 text-slate-400 rounded-full flex items-center justify-center mx-auto mb-4 text-3xl">
                        <i class="fa-solid fa-house-chimney-crack"></i>
                    </div>
                    <h3 class="text-2xl font-editorial font-bold text-slate-900 mb-2">No hay resultados</h3>
                    <p class="text-slate-500">No hemos encontrado inmuebles que coincidan con estos filtros.</p>
                </div>
            <?php else: ?>
                <section class="space-y-5">
                    <div class="flex items-end justify-between gap-4">
                        <div>
                            <p class="label-mono text-[11px] uppercase tracking-[0.22em] text-slate-500">Cartera pública</p>
                            <h2 class="font-editorial text-3xl md:text-4xl font-bold text-slate-900 mt-2">Explora la colección activa</h2>
                        </div>
                        <span class="pill pill-soft"><?php echo count($properties); ?> inmuebles</span>
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-8">
                        <?php foreach ($properties as $property): ?>
                            <article class="property-card shell-card rounded-[30px] overflow-hidden group flex flex-col">
                                <div class="relative h-72 overflow-hidden bg-slate-100">
                                    <?php if (!empty($property['main_image'])): ?>
                                        <img src="../../../<?php echo s((string) $property['main_image']); ?>" alt="<?php echo s((string) $property['title']); ?>" class="w-full h-full object-cover transition-transform duration-700 group-hover:scale-105">
                                    <?php else: ?>
                                        <div class="w-full h-full flex items-center justify-center text-slate-300">
                                            <i class="fa-regular fa-image text-5xl"></i>
                                        </div>
                                    <?php endif; ?>
                                    <div class="absolute top-4 left-4 flex flex-col gap-2">
                                        <span class="bg-white/90 backdrop-blur text-slate-900 text-xs font-bold uppercase tracking-wider px-3 py-1.5 rounded-lg shadow-xs"><?php echo s(re_get_transaction_type_label((string) $property['transaction_type'])); ?></span>
                                        <?php if ((string) $property['status'] === 'reserved'): ?><span class="bg-amber-500 text-white text-xs font-bold uppercase tracking-wider px-3 py-1.5 rounded-lg shadow-xs">Reservado</span><?php endif; ?>
                                        <?php if (!empty($property['is_featured'])): ?><span class="bg-teal-700 text-white text-xs font-bold uppercase tracking-wider px-3 py-1.5 rounded-lg shadow-xs">Destacada</span><?php endif; ?>
                                    </div>
                                </div>
                                <div class="p-6 flex flex-col flex-1">
                                    <h2 class="text-2xl font-editorial font-bold text-slate-900 leading-tight"><?php echo s((string) $property['title']); ?></h2>
                                    <p class="text-3xl font-editorial font-bold text-teal-700 mt-4"><?php echo s(re_get_price_label($property)); ?><?php if ((string) $property['transaction_type'] === 'rent' && empty($property['price_on_request'])) echo '<span class="text-sm font-sans text-slate-500 font-normal"> /mes</span>'; ?></p>
                                    <p class="text-sm text-slate-500 mt-4 flex items-center gap-2"><i class="fa-solid fa-location-dot text-slate-400"></i><?php echo s(implode(' · ', array_filter([(string) ($property['city'] ?? ''), (string) ($property['zone_label'] ?? '')])) ?: 'Ubicación no especificada'); ?></p>
                                    <p class="text-sm text-slate-600 mt-4 leading-6"><?php echo s(mb_strimwidth(re_get_public_description($property) ?: 'Ficha pública preparada para consulta comercial directa.', 0, 120, '...')); ?></p>
                                    <div class="grid grid-cols-3 gap-2 py-5 border-t border-slate-100 mt-auto">
                                        <div class="flex flex-col items-center justify-center p-2 rounded-lg bg-slate-50 text-slate-600"><i class="fa-solid fa-maximize text-lg mb-1 opacity-70"></i><span class="text-xs font-semibold"><?php echo (int) ($property['surface_area'] ?? 0); ?> m²</span></div>
                                        <div class="flex flex-col items-center justify-center p-2 rounded-lg bg-slate-50 text-slate-600"><i class="fa-solid fa-bed text-lg mb-1 opacity-70"></i><span class="text-xs font-semibold"><?php echo (int) ($property['bedrooms'] ?? 0); ?> Hab.</span></div>
                                        <div class="flex flex-col items-center justify-center p-2 rounded-lg bg-slate-50 text-slate-600"><i class="fa-solid fa-bath text-lg mb-1 opacity-70"></i><span class="text-xs font-semibold"><?php echo (int) ($property['bathrooms'] ?? 0); ?> Baños</span></div>
                                    </div>
                                    <div class="pt-4">
                                        <a href="<?php echo s($detailUrl((string) $property['slug'])); ?>" class="block w-full py-3 text-center bg-slate-900 text-white rounded-xl font-bold text-sm hover:bg-teal-700 transition-colors shadow-xs">Ver ficha del inmueble</a>
                                    </div>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                </section>
            <?php endif; ?>
        </main>
    <?php endif; ?>

    <footer class="px-6 py-10 text-center text-slate-500">
        <p class="text-sm font-medium">Catálogo inmobiliario gestionado desde el CRM.</p>
    </footer>

    <script>
    (() => {
        const node = document.getElementById('re-public-map');
        if (!node || node.dataset.mapReady === '1') return;

        const init = async () => {
            const lat = parseFloat(node.dataset.lat || '');
            const lng = parseFloat(node.dataset.lng || '');
            if (!Number.isFinite(lat) || !Number.isFinite(lng)) return;
            try {
                await window.CRMAssetLoader.load('geo');
            } catch (_error) {
                return;
            }
            if (!window.CoreGeoMap || typeof window.CoreGeoMap.create !== 'function' || node.dataset.mapReady === '1') return;
            const mapApi = window.CoreGeoMap.create(node, {
                center: { lat, lng },
                zoom: 15,
                doubleClickZoom: false
            });
            mapApi.setPoints([{ id: 'public-property', title: <?php echo json_encode((string) ($detailProperty['title'] ?? 'Inmueble'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>, lat, lng }]);
            node.dataset.mapReady = '1';
            [120, 350, 800].forEach((ms) => window.setTimeout(() => mapApi.map.invalidateSize(), ms));
        };

        init();
    })();
    </script>
</body>
</html>
