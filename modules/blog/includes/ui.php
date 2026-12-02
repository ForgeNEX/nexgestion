<?php
/**
 * BLOG · Sistema de diseño autocontenido.
 *
 * PROBLEMA que resuelve: el Tailwind compilado del core de producción NO
 * incluye ni los alias de color del preview (text-primary, bg-surface…) ni
 * necesariamente todas las utilidades que usan las vistas, así que el módulo
 * se renderizaba «desnudo» en el CRM real aunque en el preview se viera bien.
 *
 * SOLUCIÓN: este include emite UNA sola vez un <style> scoped bajo
 * `[data-module-root="blog"]` con un design system completo (tokens, layout,
 * tarjetas, botones, inputs, tablas, badges, toggles, modales…) clonando el
 * lenguaje visual del módulo de Formularios del core. Las vistas usan clases
 * propias con prefijo `bg-` (no las utilidades de Tailwind), de modo que el
 * aspecto es idéntico en preview y en producción, dependa o no del core.
 *
 * Helpers de componentes al final (bg_eyebrow, bg_btn, bg_badge…).
 */

if (!function_exists('bg_ui_css')) {
    function bg_ui_css(): void {
        static $done = false;
        if ($done) return;
        $done = true;
        ?>
<style id="nxbg-ui">
/* ── Tokens ─────────────────────────────────────────────────────────────── */
[data-module-root="blog"]{
  --bg-ink:#0f172a; --bg-ink-soft:#334155; --bg-muted:#54607a; --bg-faint:#6b7686;
  --bg-line:#e2e8f0; --bg-line-soft:#eef2f6; --bg-bgpage:#f6f7f9; --bg-card:#ffffff;
  --bg-accent:#4f46e5; --bg-accent-ink:#4338ca; --bg-accent-soft:#eef2ff; --bg-accent-line:#c7d2fe;
  --bg-ok:#059669; --bg-ok-soft:#ecfdf5; --bg-ok-line:#a7f3d0;
  --bg-warn:#b45309; --bg-warn-soft:#fffbeb; --bg-warn-line:#fde68a;
  --bg-danger:#dc2626; --bg-danger-soft:#fef2f2; --bg-danger-line:#fecaca;
  --bg-r:16px; --bg-r-sm:10px; --bg-r-xs:8px;
  --bg-font:'Inter',ui-sans-serif,system-ui,-apple-system,'Segoe UI',Roboto,sans-serif;
  --bg-mono:ui-monospace,'SFMono-Regular','JetBrains Mono',monospace;
  --bg-shadow:0 1px 2px rgba(15,23,42,.04),0 1px 3px rgba(15,23,42,.06);
  --bg-shadow-lg:0 10px 30px -8px rgba(15,23,42,.18),0 4px 10px -4px rgba(15,23,42,.10);
}
/* Reset scoped: mata la serif del navegador y normaliza dentro del módulo */
[data-module-root="blog"]{font-family:var(--bg-font);color:var(--bg-ink);font-size:14px;line-height:1.55;-webkit-font-smoothing:antialiased;box-sizing:border-box;}
[data-module-root="blog"] *,[data-module-root="blog"] *::before,[data-module-root="blog"] *::after{box-sizing:border-box;}
[data-module-root="blog"] h1,[data-module-root="blog"] h2,[data-module-root="blog"] h3,[data-module-root="blog"] h4,[data-module-root="blog"] p{margin:0;}
[data-module-root="blog"] a{color:inherit;text-decoration:none;}
[data-module-root="blog"] img{max-width:100%;display:block;}
[data-module-root="blog"] button{font-family:inherit;}
/* Iconos SVG inline (bg_ico): tamaño por defecto; los contextos (.bg-btn svg,
   .bg-kpi-lbl svg…) lo afinan con reglas más específicas. */
[data-module-root="blog"] .bg-svg{width:16px;height:16px;flex:none;display:inline-block;vertical-align:-3px;}
@keyframes nxbgspin{to{transform:rotate(360deg)}}

/* ── Layout ─────────────────────────────────────────────────────────────── */
.bg-wrap{background:var(--bg-bgpage);min-height:100vh;padding:22px 26px 40px;}
.bg-shell{width:100%;display:flex;flex-direction:column;gap:18px;}
.bg-stack{display:flex;flex-direction:column;gap:18px;}
.bg-row{display:flex;flex-wrap:wrap;gap:12px;}
.bg-row-between{display:flex;flex-wrap:wrap;align-items:flex-start;justify-content:space-between;gap:14px;}
.bg-grow{flex:1;min-width:0;}
.bg-hide{display:none!important;}

/* ── Tarjetas ───────────────────────────────────────────────────────────── */
.bg-card{background:var(--bg-card);border:1px solid var(--bg-line);border-radius:var(--bg-r);box-shadow:var(--bg-shadow);}
.bg-card-pad{padding:20px 22px;}
.bg-card-hd{padding:18px 22px;border-bottom:1px solid var(--bg-line-soft);}
.bg-card-bd{padding:20px 22px;}

/* ── Eyebrow + títulos ──────────────────────────────────────────────────── */
.bg-eyebrow{font-family:var(--bg-mono);font-size:10.5px;letter-spacing:.14em;text-transform:uppercase;color:var(--bg-faint);font-weight:600;}
.bg-h1{font-size:22px;font-weight:800;letter-spacing:-.02em;color:var(--bg-ink);margin-top:4px;}
.bg-h2{font-size:16px;font-weight:700;letter-spacing:-.01em;color:var(--bg-ink);}
.bg-h3{font-size:13.5px;font-weight:700;color:var(--bg-ink);}
.bg-sub{font-size:13px;color:var(--bg-muted);margin-top:4px;}
.bg-label:not(.ui-field-label){display:block;font-family:var(--bg-mono);font-size:10.5px;letter-spacing:.1em;text-transform:uppercase;color:var(--bg-muted);font-weight:600;margin-bottom:6px;}
.bg-muted{color:var(--bg-muted);} .bg-faint{color:var(--bg-faint);}
.bg-mono{font-family:var(--bg-mono);}

/* ── Botones ────────────────────────────────────────────────────────────── */
.bg-btn{display:inline-flex;align-items:center;justify-content:center;gap:7px;height:38px;padding:0 15px;border-radius:var(--bg-r-sm);
  font-size:13px;font-weight:600;cursor:pointer;border:1px solid var(--bg-line);background:var(--bg-card);color:var(--bg-ink-soft);
  transition:background .15s,border-color .15s,color .15s,box-shadow .15s,transform .05s;white-space:nowrap;line-height:1;}
.bg-btn:hover{border-color:#cbd5e1;background:#f8fafc;color:var(--bg-ink);}
.bg-btn:active{transform:translateY(.5px);}
.bg-btn svg,.bg-btn i{width:15px;height:15px;flex:none;}
/* Primario = acento índigo vivo (NO azul marino): así destaca SIEMPRE, tanto
   sobre fondo claro como sobre chrome oscuro del CRM. El navy #0f172a se fundía
   con los temas oscuros y el botón parecía invisible hasta pasar el puntero. */
.bg-btn-primary{background:var(--bg-accent);border-color:var(--bg-accent);color:#fff;box-shadow:0 1px 2px rgba(79,70,229,.25);}
.bg-btn-primary:hover{background:var(--bg-accent-ink);border-color:var(--bg-accent-ink);color:#fff;box-shadow:0 6px 16px -4px rgba(79,70,229,.55);}
.bg-btn-accent{background:var(--bg-accent);border-color:var(--bg-accent);color:#fff;}
.bg-btn-accent:hover{background:var(--bg-accent-ink);border-color:var(--bg-accent-ink);color:#fff;}
.bg-btn-ghost{border-color:transparent;background:transparent;color:var(--bg-muted);}
.bg-btn-ghost:hover{background:#f1f5f9;color:var(--bg-ink);}
.bg-btn-danger{color:var(--bg-danger);border-color:var(--bg-danger-line);background:var(--bg-danger-soft);}
.bg-btn-danger:hover{background:#fee2e2;border-color:#fca5a5;color:#b91c1c;}
.bg-btn-sm{height:32px;padding:0 11px;font-size:12px;}
.bg-btn-icon{width:34px;height:34px;padding:0;border-radius:var(--bg-r-xs);color:var(--bg-muted);}
.bg-btn-icon:hover{color:var(--bg-accent);border-color:var(--bg-accent-line);background:var(--bg-accent-soft);}
.bg-btn-icon.is-danger:hover{color:var(--bg-danger);border-color:var(--bg-danger-line);background:var(--bg-danger-soft);}
.bg-btn-block{width:100%;}

/* ── Inputs ─────────────────────────────────────────────────────────────── */
.bg-input:not(.ui-field),.bg-select:not(.ui-field),.bg-textarea:not(.ui-field){width:100%;height:38px;padding:0 12px;border:1px solid var(--bg-line);border-radius:var(--bg-r-sm);
  background:#fff;color:var(--bg-ink);font-size:13px;font-family:inherit;transition:border-color .15s,box-shadow .15s;outline:none;}
.bg-textarea:not(.ui-field){height:auto;min-height:88px;padding:10px 12px;resize:vertical;line-height:1.6;}
.bg-input:not(.ui-field):focus,.bg-select:not(.ui-field):focus,.bg-textarea:not(.ui-field):focus{border-color:var(--bg-accent);box-shadow:0 0 0 3px rgba(79,70,229,.12);}
.bg-input:not(.ui-field)::placeholder,.bg-textarea:not(.ui-field)::placeholder{color:var(--bg-faint);}
.bg-select:not(.ui-field){appearance:none;-webkit-appearance:none;background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='16' height='16' viewBox='0 0 24 24' fill='none' stroke='%2364748b' stroke-width='2.5' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpolyline points='6 9 12 15 18 9'/%3E%3C/svg%3E");background-repeat:no-repeat;background-position:right 10px center;padding-right:34px;cursor:pointer;}
.bg-field{display:flex;flex-direction:column;}
.bg-field + .bg-field{margin-top:14px;}
.bg-hint{font-size:11.5px;color:var(--bg-faint);margin-top:6px;}
.bg-search{position:relative;}
.bg-search .bg-input:not(.ui-field){padding-left:36px;}
.bg-search svg{position:absolute;left:12px;top:50%;transform:translateY(-50%);width:15px;height:15px;color:var(--bg-faint);pointer-events:none;}

/* ── Tablas ─────────────────────────────────────────────────────────────── */
.bg-table-wrap{overflow-x:auto;}
.bg-table{width:100%;border-collapse:collapse;font-size:13px;}
.bg-table thead th{background:#f8fafc;border-bottom:1px solid var(--bg-line);padding:11px 14px;text-align:left;
  font-family:var(--bg-mono);font-size:10.5px;letter-spacing:.08em;text-transform:uppercase;color:var(--bg-muted);font-weight:600;white-space:nowrap;}
.bg-table thead th a{display:inline-flex;align-items:center;gap:5px;color:inherit;}
.bg-table thead th a:hover{color:var(--bg-ink);}
.bg-table tbody td{padding:13px 14px;border-bottom:1px solid var(--bg-line-soft);vertical-align:middle;}
.bg-table tbody tr:last-child td{border-bottom:0;}
.bg-table tbody tr:hover{background:#fafbfc;}
.bg-cell-title{font-weight:600;color:var(--bg-ink);}
.bg-cell-sub{font-size:11.5px;color:var(--bg-faint);margin-top:2px;}
.bg-actions{display:flex;align-items:center;gap:6px;justify-content:flex-end;}
.bg-thumb{width:52px;height:38px;border-radius:var(--bg-r-xs);object-fit:cover;background:#f1f5f9;border:1px solid var(--bg-line-soft);}
.bg-thumb-ph{display:flex;align-items:center;justify-content:center;color:var(--bg-faint);}

/* ── Badges / chips ─────────────────────────────────────────────────────── */
.bg-badge{display:inline-flex;align-items:center;gap:5px;padding:3px 10px;border-radius:999px;font-size:11.5px;font-weight:600;line-height:1.4;border:1px solid transparent;}
.bg-badge-dot::before{content:"";width:6px;height:6px;border-radius:999px;background:currentColor;}
.bg-badge-ok{background:var(--bg-ok-soft);color:var(--bg-ok);border-color:var(--bg-ok-line);}
.bg-badge-warn{background:var(--bg-warn-soft);color:var(--bg-warn);border-color:var(--bg-warn-line);}
.bg-badge-mute{background:#f1f5f9;color:var(--bg-muted);border-color:var(--bg-line);}
.bg-badge-accent{background:var(--bg-accent-soft);color:var(--bg-accent-ink);border-color:var(--bg-accent-line);}
.bg-chip{display:inline-flex;align-items:center;gap:6px;padding:4px 6px 4px 11px;border-radius:999px;background:var(--bg-accent-soft);border:1px solid var(--bg-accent-line);color:var(--bg-accent-ink);font-size:11.5px;font-weight:600;}
.bg-chip a{display:inline-flex;width:16px;height:16px;align-items:center;justify-content:center;border-radius:999px;}
.bg-chip a:hover{background:#dbe1ff;}

/* ── KPIs ───────────────────────────────────────────────────────────────── */
.bg-kpis{display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:12px;}
.bg-kpi{background:var(--bg-card);border:1px solid var(--bg-line);border-radius:var(--bg-r);padding:15px 17px;box-shadow:var(--bg-shadow);}
.bg-kpi-lbl{display:flex;align-items:center;gap:7px;font-size:12px;color:var(--bg-muted);font-weight:500;}
.bg-kpi-lbl svg,.bg-kpi-lbl i{width:15px;height:15px;}
.bg-kpi-val{font-size:26px;font-weight:800;letter-spacing:-.02em;color:var(--bg-ink);margin-top:7px;line-height:1;}
.bg-kpi-sub{font-size:11.5px;color:var(--bg-faint);margin-top:5px;}

/* ── Tabs ───────────────────────────────────────────────────────────────── */
.bg-tabs{display:flex;flex-wrap:wrap;gap:4px;border-bottom:1px solid var(--bg-line);padding:0 2px;}
.bg-tab{display:inline-flex;align-items:center;gap:7px;padding:9px 13px;font-size:13px;font-weight:600;color:var(--bg-muted);
  border-bottom:2px solid transparent;margin-bottom:-1px;cursor:pointer;transition:color .15s,border-color .15s;}
.bg-tab:hover{color:var(--bg-ink);}
.bg-tab.is-active{color:var(--bg-accent-ink);border-bottom-color:var(--bg-accent);}
.bg-tab svg,.bg-tab i{width:15px;height:15px;}

/* ── Toggles / switches ─────────────────────────────────────────────────── */
.bg-switch-row{display:flex;align-items:center;justify-content:space-between;gap:14px;padding:11px 0;border-bottom:1px solid var(--bg-line-soft);}
.bg-switch-row:last-child{border-bottom:0;}
.bg-switch{position:relative;flex:none;width:40px;height:23px;border-radius:999px;background:#cbd5e1;cursor:pointer;transition:background .18s;border:0;padding:0;}
.bg-switch::after{content:"";position:absolute;top:2px;left:2px;width:19px;height:19px;border-radius:999px;background:#fff;box-shadow:0 1px 2px rgba(0,0,0,.25);transition:transform .18s;}
.bg-switch.is-on{background:var(--bg-accent);}
.bg-switch.is-on::after{transform:translateX(17px);}

/* ── Modal ──────────────────────────────────────────────────────────────── */
.bg-modal-ov{position:fixed;inset:0;background:rgba(15,23,42,.5);backdrop-filter:blur(2px);z-index:9998;display:flex;align-items:flex-start;justify-content:center;padding:5vh 16px;overflow-y:auto;}
.bg-modal{background:var(--bg-card);border-radius:var(--bg-r);box-shadow:var(--bg-shadow-lg);width:100%;max-width:560px;overflow:hidden;}
.bg-modal-lg{max-width:820px;}
.bg-modal-hd{display:flex;align-items:center;justify-content:space-between;gap:14px;padding:17px 20px;border-bottom:1px solid var(--bg-line-soft);}
.bg-modal-bd{padding:20px;}
.bg-modal-ft{display:flex;align-items:center;justify-content:flex-end;gap:10px;padding:15px 20px;border-top:1px solid var(--bg-line-soft);background:#fafbfc;}
.bg-x{width:32px;height:32px;border-radius:var(--bg-r-xs);display:inline-flex;align-items:center;justify-content:center;color:var(--bg-muted);cursor:pointer;border:0;background:transparent;}
.bg-x:hover{background:#f1f5f9;color:var(--bg-ink);}

/* ── Code box ───────────────────────────────────────────────────────────── */
.bg-code{font-family:var(--bg-mono);font-size:12px;background:#0f172a;color:#e2e8f0;border-radius:var(--bg-r-sm);padding:13px 14px;line-height:1.55;white-space:pre-wrap;word-break:break-all;border:1px solid #1e293b;}
.bg-note{display:flex;gap:9px;font-size:12px;color:var(--bg-warn);background:var(--bg-warn-soft);border:1px solid var(--bg-warn-line);border-radius:var(--bg-r-sm);padding:10px 12px;}
.bg-note svg,.bg-note i{width:15px;height:15px;flex:none;margin-top:1px;}

/* ── Toast ──────────────────────────────────────────────────────────────── */
.bg-toast{position:fixed;right:20px;bottom:20px;z-index:9999;display:flex;align-items:center;gap:9px;background:#0f172a;color:#fff;
  padding:12px 16px;border-radius:var(--bg-r-sm);font-size:13px;font-weight:500;box-shadow:var(--bg-shadow-lg);
  opacity:0;transform:translateY(10px);transition:opacity .25s,transform .25s;}
.bg-toast.is-on{opacity:1;transform:none;}
.bg-toast.is-err{background:#b91c1c;}
.bg-toast svg,.bg-toast i{width:16px;height:16px;}

/* ── Empty / dropdown / misc ────────────────────────────────────────────── */
.bg-empty{text-align:center;padding:46px 20px;color:var(--bg-muted);}
.bg-empty svg,.bg-empty i{width:34px;height:34px;color:var(--bg-faint);margin:0 auto 12px;}
[x-cloak]{display:none!important;}
.bg-dd{position:relative;}
.bg-dd-menu{position:absolute;right:0;top:calc(100% + 6px);z-index:50;min-width:210px;background:#fff;border:1px solid var(--bg-line);border-radius:var(--bg-r-sm);box-shadow:var(--bg-shadow-lg);padding:6px;}
.bg-dd-item{display:flex;align-items:center;gap:9px;width:100%;padding:9px 10px;border-radius:var(--bg-r-xs);font-size:12.5px;color:var(--bg-ink-soft);cursor:pointer;border:0;background:transparent;text-align:left;}
.bg-dd-item:hover{background:#f1f5f9;color:var(--bg-ink);}
.bg-dd-item svg,.bg-dd-item i{width:15px;height:15px;color:var(--bg-faint);}
.bg-dd-menu [data-blog-menu-action]{width:100%;justify-content:flex-start;}
.bg-pager{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;padding-top:4px;}
.bg-pager-nums{display:flex;gap:4px;}
.bg-pager-nums a,.bg-pager-nums span{min-width:32px;height:32px;padding:0 8px;display:inline-flex;align-items:center;justify-content:center;border-radius:var(--bg-r-xs);font-size:12.5px;font-weight:600;border:1px solid var(--bg-line);color:var(--bg-muted);background:#fff;}
.bg-pager-nums a:hover{border-color:var(--bg-accent-line);color:var(--bg-accent-ink);background:var(--bg-accent-soft);}
.bg-pager-nums .is-cur{background:#0f172a;border-color:#0f172a;color:#fff;}
.bg-divider{height:1px;background:var(--bg-line-soft);border:0;margin:0;}
.bg-swatch{width:20px;height:20px;border-radius:6px;border:1px solid rgba(0,0,0,.12);flex:none;}
.bg-grid-2{display:grid;grid-template-columns:1fr 1fr;gap:14px;}
@media(max-width:680px){.bg-grid-2{grid-template-columns:1fr;}.bg-wrap{padding:14px;}}
</style>
<?php
    }
}

/* ─────────────────────────────────────────────────────────────────────────
 * Helpers de componentes (devuelven HTML; usar con echo).
 * ───────────────────────────────────────────────────────────────────────── */

if (!function_exists('bg_ico')) {
    /**
     * Icono como SVG INLINE (no `<i data-lucide>`): así se ve SIEMPRE, sin
     * depender de que el core ejecute lucide.createIcons() sobre el fragmento
     * inyectado (en producción no siempre ocurre → iconos vacíos). Los paths
     * salen de includes/icons.php (extraídos de lucide v0.453).
     */
    function bg_ico(string $name, string $cls = ''): string {
        static $set = null;
        if ($set === null) {
            $f = __DIR__ . '/icons.php';
            $set = is_file($f) ? (require $f) : [];
        }
        $inner = $set[$name] ?? '';
        if ($inner === '') {
            // Fallback: si no tenemos el path, dejamos el <i data-lucide> por si
            // el core sí convierte (mejor que nada), pero no debería ocurrir.
            return '<i data-lucide="' . s($name) . '"' . ($cls ? ' class="' . s($cls) . '"' : '') . '></i>';
        }
        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" '
             . 'stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"'
             . ' class="bg-svg' . ($cls ? ' ' . s($cls) : '') . '">' . $inner . '</svg>';
    }
}

if (!function_exists('bg_status_badge')) {
    /** Badge de estado de post o blog. */
    function bg_status_badge(string $status): string {
        $map = [
            'active'    => ['bg-badge-ok',   'Activo'],
            'inactive'  => ['bg-badge-mute', 'Inactivo'],
            'published' => ['bg-badge-ok',   'Publicado'],
            'scheduled' => ['bg-badge-warn', 'Programado'],
            'draft'     => ['bg-badge-mute', 'Borrador'],
        ];
        [$cls, $lbl] = $map[$status] ?? ['bg-badge-mute', $status];
        return '<span class="bg-badge ' . $cls . ' bg-badge-dot">' . s($lbl) . '</span>';
    }
}

if (!function_exists('bg_preview_srcdoc')) {
    /**
     * Renderiza la PORTADA del blog server-side como documento HTML completo,
     * con el tema (colores/fuentes/radius) y la estructura (layout) aplicados,
     * para inyectarla en el `srcdoc` de un iframe de vista previa.
     *
     * Ventaja frente a cargar una URL pública: funciona SIEMPRE (no depende de
     * la resolución del alias público, ni de la ruta admin.php/router.php, ni
     * de X-Frame-Options), así que el preview se ve idéntico en preview y en el
     * CRM real. Es estático (sin like/compartir interactivos): es una vista
     * previa fiel del aspecto, no el embed funcional.
     */
    function bg_preview_srcdoc(array $blog): string {
        $pdo    = $GLOBALS['pdo'];
        $theme  = bg_theme($blog);
        $layout = bg_layout($blog);

        $esc = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
        $font = function (string $f): string {
            $f = trim($f);
            if ($f === '' || strtolower($f) === 'inherit') return 'inherit';
            return "'" . str_replace("'", '', $f) . "', ui-sans-serif, system-ui, sans-serif";
        };
        $perPage = max(1, min(12, (int)($layout['posts_per_page'] ?? 9)));

        // Posts publicados del blog (misma condición que la API pública)
        $posts = [];
        try {
            $st = $pdo->prepare(
                "SELECT p.*, c.name AS cat_name, c.color AS cat_color
                   FROM blog_posts p
                   LEFT JOIN blog_categories c ON c.id = p.category_id
                  WHERE p.blog_id = ? AND " . bg_public_post_where() . "
                  ORDER BY p.publish_at DESC, p.id DESC LIMIT " . $perPage);
            $st->execute([(int)$blog['id']]);
            $posts = $st->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) { $posts = []; }

        // Categorías con posts publicados (para la nav)
        $cats = [];
        if (!empty($layout['show_categories_nav'])) {
            try {
                $st = $pdo->prepare(
                    "SELECT c.name, c.color, COUNT(p.id) cnt
                       FROM blog_categories c
                       JOIN blog_posts p ON p.category_id = c.id AND " . bg_public_post_where() . "
                      WHERE c.blog_id = ? GROUP BY c.id ORDER BY cnt DESC");
                $st->execute([(int)$blog['id']]);
                $cats = $st->fetchAll(PDO::FETCH_ASSOC);
            } catch (Throwable $e) { $cats = []; }
        }

        $isList = ($layout['card_style'] ?? 'grid') === 'list';
        $coverTitle = trim((string)($layout['cover_title'] ?? '')) !== '' ? $layout['cover_title'] : (string)$blog['name'];
        $coverSub   = trim((string)($layout['cover_subtitle'] ?? '')) !== '' ? $layout['cover_subtitle'] : (string)($blog['description'] ?? '');
        $bannerUrl  = bg_image_url((string)($theme['header_image'] ?? ''));
        $bannerFx   = in_array((string)($theme['header_effect'] ?? ''), ['none', 'dark', 'gradient', 'blur', 'zoom', 'grain'], true) ? (string)$theme['header_effect'] : 'none';
        $cardM      = bg_card_size_metrics((string)($layout['card_size'] ?? 'md'));

        ob_start(); ?>
<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<style>
*{box-sizing:border-box;margin:0;padding:0}
body{<?php echo bg_page_background($theme); ?>color:<?php echo $esc($theme['text']); ?>;font-family:<?php echo $font($theme['font_body']); ?>;line-height:1.6;padding:26px 22px 40px;min-height:100vh}
.wrap{max-width:1000px;margin:0 auto}
.head{text-align:center;margin:0 0 26px}
.head h1{font-family:<?php echo $font($theme['font_head']); ?>;font-size:2rem;font-weight:800;margin:0 0 8px;color:<?php echo $esc($theme['text']); ?>}
.head p{color:<?php echo $esc($theme['muted']); ?>;font-size:1.05rem}
/* Banner de cabecera: imagen propia detrás del título, más pequeña que el
   fondo de página, con efecto opcional (oscurecer/degradado/blur/zoom/grano). */
.head.has-banner{position:relative;overflow:hidden;border-radius:<?php echo $esc($theme['radius']); ?>;display:flex;align-items:center;justify-content:center;min-height:<?php echo bg_header_banner_height((string)$theme['header_height']); ?>px}
.head-bg{position:absolute;inset:0;background-size:cover;background-position:center;z-index:0}
.head-in{position:relative;z-index:2}
.head.has-banner .head-in{padding:32px 24px}
.head.has-banner h1,.head.has-banner p{color:#fff}
.fx-dark::after{content:'';position:absolute;inset:0;background:rgba(0,0,0,.45);z-index:1}
.fx-gradient::after{content:'';position:absolute;inset:0;background:linear-gradient(180deg,rgba(0,0,0,.08),rgba(0,0,0,.72));z-index:1}
.fx-blur{filter:blur(9px);transform:scale(1.12)}
.fx-zoom{animation:headzoom 14s ease-in-out infinite alternate}
@keyframes headzoom{from{transform:scale(1)}to{transform:scale(1.14)}}
.fx-grain::after{content:'';position:absolute;inset:0;z-index:1;opacity:.22;mix-blend-mode:overlay;background-image:url("data:image/svg+xml;utf8,<svg xmlns='http://www.w3.org/2000/svg'><filter id='n'><feTurbulence type='fractalNoise' baseFrequency='0.9' numOctaves='2' stitchTiles='stitch'/></filter><rect width='100%25' height='100%25' filter='url(%23n)'/></svg>")}
.cats{display:flex;flex-wrap:wrap;gap:8px;justify-content:center;margin:0 0 24px}
.cat{border:1.5px solid <?php echo $esc($theme['muted']); ?>55;background:<?php echo $esc($theme['surface']); ?>;color:<?php echo $esc($theme['text']); ?>;border-radius:999px;padding:5px 13px;font-size:.82rem}
.grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(<?php echo (int)$cardM['grid_min']; ?>px,1fr));gap:20px}
.grid.list{grid-template-columns:1fr}
.card{background:<?php echo $esc($theme['surface']); ?>;border-radius:<?php echo $esc($theme['radius']); ?>;overflow:hidden;box-shadow:0 1px 3px rgba(0,0,0,.08),0 6px 18px rgba(0,0,0,.06);display:flex;flex-direction:column}
.list .card{flex-direction:row}
.card-img{aspect-ratio:16/9;overflow:hidden;background:<?php echo $esc($theme['muted']); ?>22}
.list .card-img{width:<?php echo (int)$cardM['list_img']; ?>px;flex:0 0 <?php echo (int)$cardM['list_img']; ?>px;aspect-ratio:16/10}
.card-img img{width:100%;height:100%;object-fit:cover;display:block}
.card-b{padding:<?php echo $esc($cardM['pad']); ?>;display:flex;flex-direction:column;gap:8px}
.badge{align-self:flex-start;font-size:.7rem;font-weight:700;text-transform:uppercase;letter-spacing:.04em;color:#fff;background:<?php echo $esc($theme['primary']); ?>;padding:3px 10px;border-radius:999px}
.card h3{font-family:<?php echo $font($theme['font_head']); ?>;font-size:<?php echo $esc($cardM['title']); ?>;font-weight:700;color:<?php echo $esc($theme['text']); ?>;line-height:1.35}
.ex{color:<?php echo $esc($theme['muted']); ?>;font-size:.9rem}
.tags{display:flex;flex-wrap:wrap;gap:6px}
.tag{font-size:.76rem;color:<?php echo $esc($theme['primary']); ?>}
.meta{display:flex;align-items:center;gap:14px;color:<?php echo $esc($theme['muted']); ?>;font-size:.8rem;margin-top:2px}
.like{display:inline-flex;align-items:center;gap:5px}
.empty{text-align:center;color:<?php echo $esc($theme['muted']); ?>;padding:50px 0}
.demo-note{text-align:center;font-size:.8rem;color:<?php echo $esc($theme['muted']); ?>;border:1px dashed <?php echo $esc($theme['muted']); ?>66;border-radius:999px;padding:7px 16px;margin:0 auto 20px;max-width:520px}
.demo-note b{color:<?php echo $esc($theme['primary']); ?>}
</style></head>
<body><div class="wrap">
  <?php if (!empty($layout['show_cover_header'])): ?>
  <div class="head<?php echo $bannerUrl !== '' ? ' has-banner' : ''; ?>">
    <?php if ($bannerUrl !== ''): ?><div class="head-bg<?php echo $bannerFx !== 'none' ? ' fx-' . $bannerFx : ''; ?>" style="background-image:url('<?php echo $esc($bannerUrl); ?>')"></div><?php endif; ?>
    <div class="head-in"><h1><?php echo $esc($coverTitle); ?></h1><?php if ($coverSub !== ''): ?><p><?php echo $esc($coverSub); ?></p><?php endif; ?></div>
  </div>
  <?php endif; ?>
  <?php if ($cats): ?>
  <div class="cats"><?php foreach ($cats as $c): ?><span class="cat"><?php echo $esc($c['name']); ?></span><?php endforeach; ?></div>
  <?php endif; ?>
  <?php if (!$posts):
        // Sin posts publicados: tarjetas DEMO con el tema aplicado, para que el
        // usuario vea colores/fuentes/superficies aunque el blog esté vacío
        // (antes solo salía texto gris sobre el fondo y parecía «sin diseño»).
        $demoSvg = function (string $c1, string $c2) use ($esc): string {
            $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="640" height="360">'
                 . '<defs><linearGradient id="g" x1="0" y1="0" x2="1" y2="1">'
                 . '<stop offset="0" stop-color="' . $c1 . '"/><stop offset="1" stop-color="' . $c2 . '"/>'
                 . '</linearGradient></defs><rect width="640" height="360" fill="url(#g)"/>'
                 . '<circle cx="520" cy="80" r="140" fill="#ffffff" opacity=".12"/></svg>';
            return 'data:image/svg+xml;charset=utf-8,' . rawurlencode($svg);
        };
        $demoPosts = [
            ['t' => 'Así se verá tu primer artículo', 'e' => 'Tarjeta de ejemplo con tus colores y tipografías. Publica un post real y la sustituirá.', 'c' => 'Ejemplo', 'cov' => $demoSvg((string)$theme['primary'], (string)$theme['secondary'])],
            ['t' => 'El color principal marca los acentos', 'e' => 'Los badges de categoría, enlaces y botones usan el color principal del tema.', 'c' => 'Diseño', 'cov' => $demoSvg((string)$theme['secondary'], (string)$theme['primary'])],
            ['t' => 'Las tarjetas usan tu color de superficie', 'e' => 'Este fondo es el color «Tarjetas»; el texto y el texto suave también salen del tema.', 'c' => null, 'cov' => ''],
        ];
  ?>
  <div class="demo-note">Vista de <b>ejemplo</b> con tu tema · aún no hay posts publicados — publica el primero y aparecerá aquí.</div>
  <?php if (!$cats && !empty($layout['show_categories_nav'])): ?>
  <div class="cats"><span class="cat" style="background:<?php echo $esc($theme['primary']); ?>;border-color:<?php echo $esc($theme['primary']); ?>;color:#fff">Todos</span><span class="cat">Consejos</span><span class="cat">Noticias</span></div>
  <?php endif; ?>
  <div class="grid<?php echo $isList ? ' list' : ''; ?>">
    <?php foreach ($demoPosts as $d): ?>
    <article class="card">
      <?php if ($d['cov'] !== ''): ?><div class="card-img"><img src="<?php echo $esc($d['cov']); ?>" alt=""></div><?php endif; ?>
      <div class="card-b">
        <?php if ($d['c']): ?><span class="badge"><?php echo $esc($d['c']); ?></span><?php endif; ?>
        <h3><?php echo $esc($d['t']); ?></h3>
        <p class="ex"><?php echo $esc($d['e']); ?></p>
        <div class="meta"><span><?php echo $esc(date('d/m/Y')); ?></span><span class="like">♥ 12</span></div>
      </div>
    </article>
    <?php endforeach; ?>
  </div>
  <?php else: ?>
  <div class="grid<?php echo $isList ? ' list' : ''; ?>">
    <?php foreach ($posts as $p):
        $cover = bg_image_url((string)($p['cover_image'] ?? '')); ?>
    <article class="card">
      <?php if ($cover !== ''): ?><div class="card-img"><img src="<?php echo $esc($cover); ?>" alt=""></div><?php endif; ?>
      <div class="card-b">
        <?php if (!empty($p['cat_name'])): ?><span class="badge" style="background:<?php echo $esc($p['cat_color'] ?: $theme['primary']); ?>"><?php echo $esc($p['cat_name']); ?></span><?php endif; ?>
        <h3><?php echo $esc($p['title']); ?></h3>
        <?php if (!empty($layout['show_excerpt']) && (string)$p['excerpt'] !== ''): ?><p class="ex"><?php echo $esc($p['excerpt']); ?></p><?php endif; ?>
        <?php if (!empty($layout['show_hashtags']) && (string)$p['hashtags'] !== ''): ?>
        <div class="tags"><?php foreach (array_slice(explode(' ', (string)$p['hashtags']), 0, 4) as $h): if (trim($h) === '') continue; ?><span class="tag"><?php echo $esc($h); ?></span><?php endforeach; ?></div>
        <?php endif; ?>
        <div class="meta">
          <?php if (!empty($layout['show_date']) && $p['publish_at']): ?><span><?php echo $esc(date('d/m/Y', strtotime((string)$p['publish_at']))); ?></span><?php endif; ?>
          <?php if (!empty($layout['show_likes'])): ?><span class="like">♥ <?php echo (int)$p['likes_count']; ?></span><?php endif; ?>
          <?php if (!empty($layout['show_author']) && (string)$p['author'] !== ''): ?><span><?php echo $esc($p['author']); ?></span><?php endif; ?>
        </div>
      </div>
    </article>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
</div></body></html>
        <?php
        return (string)ob_get_clean();
    }
}

if (!function_exists('bg_template_srcdoc')) {
    /**
     * Vista previa AUTOCONTENIDA (sin blog ni BD) de un tema+layout de
     * plantilla: 2 tarjetas de ejemplo con la paleta/tipografía/fondo de la
     * plantilla. Usada en la galería blog_plantillas para que cada tarjeta
     * muestre su aspecto real dentro de un iframe srcdoc, igual que hace
     * bg_preview_srcdoc con un blog real.
     */
    function bg_template_srcdoc(array $theme, array $layout, string $name): string {
        $theme = array_merge(bg_theme_defaults(), $theme);
        $esc = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
        $font = function (string $f): string {
            $f = trim($f);
            if ($f === '' || strtolower($f) === 'inherit') return 'inherit';
            return "'" . str_replace("'", '', $f) . "', ui-sans-serif, system-ui, sans-serif";
        };
        $isList = ($layout['card_style'] ?? 'grid') === 'list';
        $demoSvg = function (string $c1, string $c2): string {
            $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="640" height="360">'
                 . '<defs><linearGradient id="g" x1="0" y1="0" x2="1" y2="1">'
                 . '<stop offset="0" stop-color="' . $c1 . '"/><stop offset="1" stop-color="' . $c2 . '"/>'
                 . '</linearGradient></defs><rect width="640" height="360" fill="url(#g)"/>'
                 . '<circle cx="520" cy="80" r="140" fill="#ffffff" opacity=".12"/></svg>';
            return 'data:image/svg+xml;charset=utf-8,' . rawurlencode($svg);
        };
        $cards = [
            ['t' => $name, 'e' => 'Así se ven los títulos y el texto con esta plantilla.', 'c' => 'Ejemplo', 'cov' => $demoSvg((string)$theme['primary'], (string)$theme['secondary'])],
            ['t' => 'Segunda tarjeta de muestra', 'e' => 'Las tarjetas usan el color de superficie y el radio de esquinas de la plantilla.', 'c' => 'Diseño', 'cov' => $demoSvg((string)$theme['secondary'], (string)$theme['primary'])],
        ];
        ob_start(); ?>
<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<style>
*{box-sizing:border-box;margin:0;padding:0}
body{<?php echo bg_page_background($theme); ?>color:<?php echo $esc($theme['text']); ?>;font-family:<?php echo $font($theme['font_body']); ?>;line-height:1.5;padding:16px 14px}
.grid{display:grid;grid-template-columns:repeat(2,1fr);gap:12px}
.grid.list{grid-template-columns:1fr}
.card{background:<?php echo $esc($theme['surface']); ?>;border-radius:<?php echo $esc($theme['radius']); ?>;overflow:hidden;box-shadow:0 1px 3px rgba(0,0,0,.08),0 6px 18px rgba(0,0,0,.06);display:flex;flex-direction:column}
.list .card{flex-direction:row}
.list .card:nth-child(even){flex-direction:row-reverse}
.card-img{aspect-ratio:16/9;overflow:hidden;background:<?php echo $esc($theme['muted']); ?>22}
.list .card-img{width:38%;flex:0 0 38%;aspect-ratio:auto}
.card-img img{width:100%;height:100%;object-fit:cover;display:block}
.card-b{padding:10px 12px;display:flex;flex-direction:column;gap:6px;min-width:0}
.badge{align-self:flex-start;font-size:.62rem;font-weight:700;text-transform:uppercase;letter-spacing:.04em;color:#fff;background:<?php echo $esc($theme['primary']); ?>;padding:2px 8px;border-radius:999px}
.card h3{font-family:<?php echo $font($theme['font_head']); ?>;font-size:.92rem;font-weight:700;color:<?php echo $esc($theme['text']); ?>;line-height:1.3}
.ex{color:<?php echo $esc($theme['muted']); ?>;font-size:.74rem}
</style></head>
<body>
  <div class="grid<?php echo $isList ? ' list' : ''; ?>">
    <?php foreach ($cards as $d): ?>
    <article class="card">
      <div class="card-img"><img src="<?php echo $esc($d['cov']); ?>" alt=""></div>
      <div class="card-b">
        <span class="badge"><?php echo $esc($d['c']); ?></span>
        <h3><?php echo $esc($d['t']); ?></h3>
        <p class="ex"><?php echo $esc($d['e']); ?></p>
      </div>
    </article>
    <?php endforeach; ?>
  </div>
</body></html>
        <?php
        return (string)ob_get_clean();
    }
}

if (!function_exists('bg_guide_button')) {
    /**
     * Botón "Guía de esta sección" (mismo patrón que gob_obras/gob_*): abre un
     * tour contextual con pasos {sel,title,text} registrados en JS bajo
     * window.bgGuideSteps.<key>. Estilo con clases bg-* propias del módulo.
     */
    function bg_guide_button(string $key): string {
        $coreAction = [
            'type' => 'button',
            'variant' => 'secondary',
            'size' => 'compact',
            'label' => 'Guía de esta sección',
            'icon' => 'info',
            'attributes' => [
                'onclick' => 'bgGuideStart(' . json_encode($key, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) . ')',
            ],
        ];
        ob_start();
        include dirname(__DIR__, 3) . '/views/partials/core_action.php';
        return (string) ob_get_clean();
    }
}

if (!function_exists('bg_guide_engine_js')) {
    /**
     * Motor del tour (una sola vez por documento, en <body>, sobrevive a los
     * swaps htmx de #main-content). Namespace propio window.bgGuideSteps /
     * bgGuideStart para no colisionar con goboGuideSteps ni con otros módulos.
     * Estilos 100% inline: no depende del <style id="nxbg-ui"> del módulo.
     */
    function bg_guide_engine_js(): string {
        return <<<'HTML'
<script data-fragment-script="bg-guide-engine">
(function () {
  if (window.__bgGuideEngineInit) return; window.__bgGuideEngineInit = true;
  window.bgGuideSteps = window.bgGuideSteps || {};
  var els = {}, state = { steps: [], i: 0 };

  function build() {
    els.backdrop = document.createElement('div');
    els.backdrop.id = 'bg-guide-backdrop';
    els.backdrop.style.cssText = 'position:fixed;inset:0;z-index:2000;background:rgba(15,23,42,.5);display:none';
    els.highlight = document.createElement('div');
    els.highlight.style.cssText = 'position:fixed;z-index:2001;border-radius:10px;box-shadow:0 0 0 3px #4f46e5,0 0 0 9999px rgba(15,23,42,.5);transition:all .2s ease;pointer-events:none;display:none';
    els.tooltip = document.createElement('div');
    els.tooltip.style.cssText = 'position:fixed;z-index:2002;width:340px;max-width:calc(100vw - 24px);background:#fff;border-radius:12px;box-shadow:0 20px 40px rgba(15,23,42,.28);border:1px solid #e2e8f0;padding:16px;display:none;font-family:inherit';
    document.body.appendChild(els.backdrop);
    document.body.appendChild(els.highlight);
    document.body.appendChild(els.tooltip);
    els.backdrop.addEventListener('click', close);
  }

  function render() {
    var step = state.steps[state.i], n = state.steps.length;
    var target = step.sel ? document.querySelector(step.sel) : null;
    var visible = !!(target && target.offsetParent !== null);

    if (visible) {
      var r = target.getBoundingClientRect();
      els.highlight.style.display = 'block';
      els.highlight.style.top = (r.top - 6) + 'px';
      els.highlight.style.left = (r.left - 6) + 'px';
      els.highlight.style.width = (r.width + 12) + 'px';
      els.highlight.style.height = (r.height + 12) + 'px';
    } else {
      els.highlight.style.display = 'none';
    }

    var prevDisabled = state.i === 0;
    els.tooltip.innerHTML =
      '<div style="display:flex;justify-content:space-between;align-items:flex-start;gap:10px;margin-bottom:8px">' +
        '<h3 style="font-size:14px;font-weight:700;color:#0f172a;margin:0;line-height:1.3">' + step.title + '</h3>' +
        '<button type="button" data-gg="close" style="border:0;background:none;cursor:pointer;color:#94a3b8;font-size:15px;line-height:1;padding:2px">✕</button>' +
      '</div>' +
      '<p style="font-size:12.5px;color:#475569;line-height:1.55;margin:0 0 14px">' + step.text + '</p>' +
      '<div style="display:flex;align-items:center;justify-content:space-between;gap:8px">' +
        '<span style="font-size:11px;color:#94a3b8;font-weight:600">Paso ' + (state.i + 1) + ' de ' + n + '</span>' +
        '<div style="display:flex;gap:6px">' +
          '<button type="button" data-gg="prev" ' + (prevDisabled ? 'disabled' : '') + ' style="padding:5px 10px;border-radius:8px;border:1px solid #cbd5e1;background:#fff;font-size:12px;font-weight:600;color:#334155;cursor:' + (prevDisabled ? 'not-allowed' : 'pointer') + ';opacity:' + (prevDisabled ? '.45' : '1') + '">Anterior</button>' +
          '<button type="button" data-gg="next" style="padding:5px 14px;border-radius:8px;border:0;background:#4f46e5;color:#fff;font-size:12px;font-weight:600;cursor:pointer">' + (state.i === n - 1 ? 'Finalizar' : 'Siguiente') + '</button>' +
        '</div>' +
      '</div>';
    els.tooltip.style.display = 'block';

    var tw = els.tooltip.offsetWidth || 340, pad = 14, tx, ty;
    if (visible) {
      var r2 = target.getBoundingClientRect();
      tx = Math.min(window.innerWidth - tw - pad, Math.max(pad, r2.left));
      ty = r2.bottom + 14;
      var th = els.tooltip.offsetHeight || 150;
      if (ty + th > window.innerHeight - pad) ty = Math.max(pad, r2.top - th - 14);
    } else {
      tx = window.innerWidth / 2 - tw / 2;
      ty = window.innerHeight / 2 - 90;
    }
    els.tooltip.style.left = tx + 'px';
    els.tooltip.style.top = ty + 'px';

    if (visible) target.scrollIntoView({ behavior: 'smooth', block: 'center' });

    els.tooltip.querySelector('[data-gg="close"]').onclick = close;
    var pb = els.tooltip.querySelector('[data-gg="prev"]');
    if (pb) pb.onclick = function () { if (state.i > 0) { state.i--; render(); } };
    els.tooltip.querySelector('[data-gg="next"]').onclick = function () {
      if (state.i < n - 1) { state.i++; render(); } else close();
    };
  }

  function close() {
    if (!els.backdrop) return;
    els.backdrop.style.display = 'none';
    els.highlight.style.display = 'none';
    els.tooltip.style.display = 'none';
  }

  window.bgGuideStart = function (key) {
    var steps = window.bgGuideSteps[key];
    if (!steps || !steps.length) return;
    if (!els.backdrop) build();
    state.i = 0; state.steps = steps;
    els.backdrop.style.display = 'block';
    render();
  };

  window.addEventListener('resize', function () {
    if (els.tooltip && els.tooltip.style.display === 'block') render();
  });
})();
</script>
HTML;
    }
}

if (!function_exists('bg_page_head')) {
    /**
     * Cabecera de página estilo Formularios: eyebrow + título + subtítulo a la
     * izquierda, slot de acciones a la derecha.
     */
    function bg_page_head(string $eyebrow, string $title, string $subtitle = '', string $actionsHtml = ''): string {
        ob_start();
        $moduleHeroKey = 'default';
        $moduleHeroTitle = html_entity_decode(strip_tags($title), ENT_QUOTES, 'UTF-8');
        $moduleHeroDescription = html_entity_decode(strip_tags($subtitle), ENT_QUOTES, 'UTF-8');
        $moduleHeroActionsHtml = $actionsHtml;
        include __DIR__ . '/../../../views/partials/module_hero.php';
        return (string) ob_get_clean();
    }
}
