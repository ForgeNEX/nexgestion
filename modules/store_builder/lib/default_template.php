<?php

if (!function_exists('store_builder_default_template')) {
    function store_builder_default_template(): array
    {
        $html = '
<main class="sb-store">
  <header class="sb-head">
    <div class="sb-topbar">
      <strong class="sb-brand">{{store_name}}</strong>
      <nav class="sb-links">
        <a href="{{store_url}}">Inicio</a>
        <a href="{{store_url}}#sb-categorias">Colecciones</a>
        <a href="{{store_url}}#sb-destacados">Destacados</a>
        <a href="{{store_url}}#sb-contacto">Novedades</a>
      </nav>
    </div>
    <div class="sb-hero">
      <div class="sb-hero-content">
        <p class="sb-kicker">{{store_tagline}}</p>
        <h1>{{hero_title}}</h1>
        <p>{{hero_text}}</p>
        <div class="sb-hero-cta">
          <a href="{{hero_cta_link}}" class="sb-btn sb-btn-primary">{{hero_cta_label}}</a>
          <a href="{{store_url}}#sb-destacados" class="sb-btn sb-btn-ghost">Explorar catálogo</a>
        </div>
      </div>
      <div class="sb-hero-image-wrap">
        <img src="https://picsum.photos/1200/820?random=81" alt="Hero tienda" />
      </div>
    </div>
  </header>

  <section class="sb-section" id="sb-categorias">
    <div class="sb-section-head">
      <h2>Colecciones</h2>
      <a href="{{store_url}}">Ver todas</a>
    </div>
    <nav class="sb-cats" data-sb-slot="home-categories"></nav>
  </section>

  <section class="sb-section" id="sb-destacados">
    <div class="sb-section-head">
      <h2>Trending Now</h2>
      <a href="{{store_url}}">Los más deseados</a>
    </div>
    <div class="sb-grid" data-sb-slot="home-products"></div>
  </section>

  <section class="sb-banner">
    <div class="sb-banner-content">
      <p class="sb-kicker">EDICIÓN LIMITADA</p>
      <h3>Colección exclusiva de temporada</h3>
      <p>Descubre las nuevas tendencias con un 20% de descuento aplicado en el carrito.</p>
    </div>
    <a href="#" class="sb-btn sb-btn-white">Descubrir</a>
  </section>
</main>';

        $css = "
body { margin:0; font-family: 'Inter', system-ui, -apple-system, sans-serif; background: #f8fafc; color: #0f172a; }
.sb-store { max-width: 1400px; margin: 0 auto; padding: 24px; }
.sb-head { display: grid; gap: 24px; margin-bottom: 24px; }
.sb-topbar { display: flex; justify-content: space-between; align-items: center; background: rgba(255,255,255,0.7); border: 1px solid rgba(255,255,255,0.8); border-radius: 20px; padding: 16px 24px; backdrop-filter: blur(12px); -webkit-backdrop-filter: blur(12px); box-shadow: 0 4px 24px rgba(0,0,0,0.04); }
.sb-brand { font-size: 18px; font-weight: 800; letter-spacing: -0.02em; color: #0f172a; }
.sb-links { display: flex; gap: 24px; }
.sb-links a { color: #64748b; text-decoration: none; font-size: 14px; font-weight: 500; transition: color 0.2s; }
.sb-links a:hover { color: #0f172a; }

.sb-hero { display: grid; grid-template-columns: 1fr 1fr; gap: 32px; background: #ffffff; border: 1px solid #e2e8f0; border-radius: 32px; padding: 48px; position: relative; overflow: hidden; box-shadow: 0 10px 40px rgba(0,0,0,0.04); }
.sb-hero::before { content: ''; position: absolute; top: -50%; left: -50%; width: 200%; height: 200%; background: radial-gradient(circle at 30% 30%, rgba(37, 99, 235, 0.05), transparent 40%), radial-gradient(circle at 70% 70%, rgba(139, 92, 246, 0.05), transparent 40%); z-index: 0; pointer-events: none; }
.sb-hero-content { position: relative; z-index: 1; display: flex; flex-direction: column; justify-content: center; }
.sb-kicker { color: #2563eb; font-size: 12px; font-weight: 700; letter-spacing: 0.1em; text-transform: uppercase; margin-bottom: 16px; }
.sb-hero h1 { font-size: clamp(36px, 5vw, 64px); line-height: 1.05; font-weight: 800; letter-spacing: -0.03em; margin: 0 0 20px; color: #0f172a; }
.sb-hero p { color: #475569; font-size: 18px; line-height: 1.6; max-width: 90%; margin: 0 0 32px; }
.sb-hero-cta { display: flex; gap: 16px; flex-wrap: wrap; }

.sb-btn { display: inline-flex; align-items: center; justify-content: center; height: 48px; padding: 0 24px; border-radius: 14px; font-size: 15px; font-weight: 600; text-decoration: none; transition: all 0.2s; cursor: pointer; border: none;}
.sb-btn-primary { background: #0f172a; color: #ffffff; box-shadow: 0 4px 20px rgba(15, 23, 42, 0.15); }
.sb-btn-primary:hover { background: #1e293b; transform: translateY(-2px); box-shadow: 0 6px 24px rgba(15, 23, 42, 0.25); }
.sb-btn-ghost { background: #f8fafc; color: #334155; border: 1px solid #e2e8f0; }
.sb-btn-ghost:hover { background: #f1f5f9; border-color: #cbd5e1; }
.sb-btn-white { background: #ffffff; color: #0f172a; box-shadow: 0 4px 12px rgba(0,0,0,0.05); }
.sb-btn-white:hover { transform: translateY(-2px); box-shadow: 0 8px 24px rgba(0,0,0,0.1); }

.sb-hero-image-wrap { position: relative; z-index: 1; border-radius: 24px; overflow: hidden; box-shadow: 0 20px 40px rgba(0,0,0,0.08); border: 1px solid rgba(0,0,0,0.05); }
.sb-hero img { width: 100%; height: 100%; object-fit: cover; aspect-ratio: 4/3; transition: transform 0.7s; }
.sb-hero-image-wrap:hover img { transform: scale(1.05); }

.sb-section { background: #ffffff; border: 1px solid #e2e8f0; border-radius: 32px; padding: 40px; margin-bottom: 24px; box-shadow: 0 10px 30px rgba(0,0,0,0.02); }
.sb-section-head { display: flex; justify-content: space-between; align-items: flex-end; margin-bottom: 32px; }
.sb-section-head h2 { font-size: 32px; font-weight: 700; letter-spacing: -0.02em; margin: 0; color: #0f172a; }
.sb-section-head a { color: #2563eb; text-decoration: none; font-weight: 500; transition: color 0.2s; }
.sb-section-head a:hover { color: #1d4ed8; }

.sb-cats { display: grid; grid-template-columns: repeat(auto-fill, minmax(200px, 1fr)); gap: 16px; }
.sb-cat { display: flex; align-items: center; justify-content: center; height: 56px; padding: 0 24px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 16px; color: #475569; text-decoration: none; font-weight: 500; transition: all 0.2s; }
.sb-cat:hover { background: #ffffff; border-color: #cbd5e1; box-shadow: 0 4px 12px rgba(0,0,0,0.03); transform: translateY(-2px); color: #0f172a; }
.sb-cat.active { background: #0f172a; color: #ffffff; border-color: #0f172a; }

.sb-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); gap: 24px; }
.sbp-card { background: #ffffff; border: 1px solid #e2e8f0; border-radius: 24px; overflow: hidden; display: flex; flex-direction: column; transition: all 0.3s; box-shadow: 0 4px 20px rgba(0,0,0,0.02); }
.sbp-card:hover { transform: translateY(-4px); border-color: #cbd5e1; box-shadow: 0 16px 40px rgba(0,0,0,0.08); }
.sbp-image-link { display: block; overflow: hidden; aspect-ratio: 1; }
.sbp-image { width: 100%; height: 100%; object-fit: cover; transition: transform 0.5s; background: #f1f5f9; }
.sbp-card:hover .sbp-image { transform: scale(1.05); }
.sbp-body { padding: 24px; display: flex; flex-direction: column; flex: 1; }
.sbp-sku { color: #2563eb; font-size: 12px; font-weight: 700; letter-spacing: 0.1em; margin: 0 0 8px; }
.sbp-name { font-size: 20px; font-weight: 600; margin: 0 0 12px; }
.sbp-name a { color: #0f172a; text-decoration: none; }
.sbp-desc { color: #64748b; font-size: 14px; line-height: 1.6; margin: 0; flex: 1; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
.sbp-row { display: flex; justify-content: space-between; align-items: center; margin-top: 24px; padding-top: 20px; border-top: 1px solid #f1f5f9; }
.sbp-price { font-size: 22px; font-weight: 700; color: #0f172a; }
.sbp-btn { height: 40px; padding: 0 20px; border-radius: 12px; border: none; background: #f8fafc; color: #0f172a; font-weight: 600; cursor: pointer; transition: all 0.2s; border: 1px solid #e2e8f0;}
.sbp-btn:hover { background: #0f172a; color: #ffffff; border-color: #0f172a; transform: scale(1.02); }

.sb-banner { display: flex; justify-content: space-between; align-items: center; background: linear-gradient(135deg, #0f172a, #1e293b); border-radius: 32px; padding: 48px; margin-bottom: 24px; position: relative; overflow: hidden; box-shadow: 0 20px 40px rgba(15,23,42,0.15); }
.sb-banner::before { content: ''; position: absolute; inset: 0; background: url(\"data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHdpZHRoPSIyMCIgaGVpZ2h0PSIyMCI+PGNpcmNsZSBjeD0iMiIgY3k9IjIiIHI9IjIiIGZpbGw9IiNmZmYiIGZpbGwtb3BhY2l0eT0iMC4wNSIvPjwvc3ZnPg==\"); z-index: 0; }
.sb-banner-content { position: relative; z-index: 1; }
.sb-banner h3 { font-size: 36px; font-weight: 800; margin: 0 0 12px; color: #ffffff; }
.sb-banner p { color: #94a3b8; font-size: 18px; margin: 0; max-width: 600px; }
.sb-banner .sb-btn { position: relative; z-index: 1; }

@media (max-width: 1024px) {
  .sb-hero { grid-template-columns: 1fr; padding: 32px; }
  .sb-hero-content { order: 2; text-align: center; align-items: center; }
  .sb-hero p { max-width: 100%; }
  .sb-hero-cta { justify-content: center; }
  .sb-hero-image-wrap { order: 1; margin-bottom: 24px; }
  .sb-banner { flex-direction: column; align-items: flex-start; gap: 24px; padding: 32px; }
  .sb-section { padding: 24px; }
}
";

        return ['html' => $html, 'css' => $css];
    }
}
