<?php
/**
 * Grupo Huerta ERP · mount sidebar.main.
 *
 * Enlace a la portada (hue_flujo) + todas las pantallas del módulo agrupadas
 * según el organigrama del cliente (Fibra, Reformas, Administración, Almacén y
 * vehículos, Contabilidad, Cobros, Rentabilidad, Campo, Ajustes). Solo se listan
 * las pantallas que el grupo del usuario puede ver; la activa se resalta (y se
 * re-resalta al navegar por htmx). Los grupos se pliegan (<details>): se abre el
 * de la pantalla activa.
 *
 * Incluye la red de seguridad del carril del core: define setSidebarGroup /
 * isSidebarGroup SOLO si faltan y, en ese caso, al pulsar el icono del módulo
 * navega a la portada disparando el enlace a[data-module-root="huerta_erp"].
 */
$hueSbGrupos = [];
$hueSbFactUrl = 'admin.php?view=invoices';
$hueSbActiva = preg_replace('/[^a-z_]/', '', (string) ($_GET['view'] ?? ''));
try {
    require_once __DIR__ . '/../includes/hue_flujo.php';
    $hueSbPdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
    if ($hueSbPdo instanceof PDO) {
        $hueSbFactUrl = hue_facturacion_core_url($hueSbPdo);
    }
    foreach (hue_nav_grupos() as $grp) {
        $links = [];
        foreach ($grp['links'] as $l) {
            if ($l[0] === '' || tec_puede($l[0] . '.ver')) {
                $links[] = $l;
            }
        }
        if ($links !== []) {
            $grp['links'] = $links;
            $hueSbGrupos[] = $grp;
        }
    }
    $hueSbPortada = tec_puede('hue_flujo.ver');
} catch (Throwable $e) {
    $hueSbGrupos = [];
    $hueSbPortada = true;
}
$hueSbE = static function ($value): string { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); };
$hueSbLinkCls = 'hue-sb-link flex items-center gap-2.5 pl-4 pr-2.5 py-1.5 rounded-md text-[12.5px] text-white/70 hover:text-white hover:bg-white/10 transition-colors';
?>
<div class="flex flex-col hue-sb" data-module-root-group="huerta_erp" data-hue-sb>
<style>
.hue-sb .hue-sb-link.is-active{background:rgba(255,255,255,.14);color:#fff;font-weight:600;box-shadow:inset 3px 0 0 var(--hue-sb-c,#38bdf8)}
.hue-sb details > summary{list-style:none;cursor:pointer}
.hue-sb details > summary::-webkit-details-marker{display:none}
.hue-sb details > summary .hue-sb-chev{transition:transform .15s;margin-left:auto;opacity:.55}
.hue-sb details:not([open]) > summary .hue-sb-chev{transform:rotate(-90deg)}
.hue-sb .hue-sb-dot{width:7px;height:7px;border-radius:99px;flex:none}
</style>
  <?php if ($hueSbPortada): ?>
  <a href="admin.php?view=hue_flujo"
     hx-get="router.php?view=hue_flujo"
     hx-target="#main-content"
     hx-swap="innerHTML"
     hx-push-url="admin.php?view=hue_flujo"
     data-view="hue_flujo"
     class="hue-sb-link flex items-center gap-2.5 px-2.5 py-2 rounded-md text-[13px] font-semibold text-white/85 hover:text-white hover:bg-white/10 transition-colors<?php echo $hueSbActiva === 'hue_flujo' ? ' is-active' : ''; ?>"
     data-module-root="huerta_erp">
    <i data-lucide="network" class="w-4 h-4 shrink-0"></i>Grupo Huerta ERP
  </a>
  <?php endif; ?>
  <?php foreach ($hueSbGrupos as $group):
      $abierto = false;
      foreach ($group['links'] as $l) {
          if ($l[0] !== '' && $l[0] === $hueSbActiva) {
              $abierto = true;
          }
      } ?>
  <details class="hue-sb-group" <?php echo $abierto ? 'open' : ''; ?> style="--hue-sb-c:<?php echo $hueSbE($group['color']); ?>">
    <summary class="flex items-center gap-2 pl-2.5 pr-2.5 pt-2.5 pb-1 text-[10.5px] font-semibold uppercase tracking-wide text-white/45 hover:text-white/70">
      <span class="hue-sb-dot" style="background:<?php echo $hueSbE($group['color']); ?>"></span><?php echo $hueSbE($group['titulo']); ?>
      <svg class="hue-sb-chev" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
    </summary>
    <?php foreach ($group['links'] as $link):
        if ($link[0] === ''): ?>
    <a href="<?php echo $hueSbE($hueSbFactUrl); ?>" hx-boost="false" class="<?php echo $hueSbLinkCls; ?>" title="Facturación del CRM (core)">
      <i data-lucide="<?php echo $hueSbE($link[2]); ?>" class="w-4 h-4 shrink-0"></i><?php echo $hueSbE($link[1]); ?>
      <i data-lucide="external-link" class="w-3 h-3 shrink-0 opacity-60"></i>
    </a>
        <?php else: $view = $hueSbE($link[0]); ?>
    <a href="admin.php?view=<?php echo $view; ?>"
       hx-get="router.php?view=<?php echo $view; ?>"
       hx-target="#main-content"
       hx-swap="innerHTML"
       hx-push-url="admin.php?view=<?php echo $view; ?>"
       data-view="<?php echo $view; ?>"
       class="<?php echo $hueSbLinkCls . ($link[0] === $hueSbActiva ? ' is-active' : ''); ?>">
      <i data-lucide="<?php echo $hueSbE($link[2]); ?>" class="w-4 h-4 shrink-0"></i><?php echo $hueSbE($link[1]); ?>
    </a>
        <?php endif; endforeach; ?>
  </details>
  <?php endforeach; ?>
</div>
<script data-fragment-script="huerta-sidebar" data-nex-rail-shim="huerta_erp">
(function () {
    // Resaltado de la pantalla activa tras navegar por htmx (el sidebar no se re-renderiza).
    function marca() {
        var box = document.querySelector('[data-hue-sb]');
        if (!box) { return; }
        var m = String(window.location.search).match(/[?&]view=([a-z_]+)/);
        if (!m) { return; }
        var v = m[1];
        box.querySelectorAll('a[data-view]').forEach(function (a) {
            var on = a.getAttribute('data-view') === v;
            a.classList.toggle('is-active', on);
            if (on) { var d = a.closest('details'); if (d && !d.open) { d.open = true; } }
        });
    }
    if (!window.__hueSbInit) {
        window.__hueSbInit = true;
        document.addEventListener('htmx:pushedIntoHistory', marca);
        document.addEventListener('htmx:afterSettle', function () { setTimeout(marca, 0); });
        window.addEventListener('popstate', marca);
    }
    marca();

    // Red de seguridad del carril: solo si el core no aporta sus funciones.
    if (typeof window.setSidebarGroup === 'function' && typeof window.isSidebarGroup === 'function') { return; }
    if (window.__nexRailShim) { return; }
    window.__nexRailShim = true;
    var KEY = 'nexSidebarGroup';
    var actual = null;
    try { actual = localStorage.getItem(KEY); } catch (e) { actual = null; }
    window.isSidebarGroup = function (g) { return actual === g; };
    window.setSidebarGroup = function (g) {
        actual = g;
        try { localStorage.setItem(KEY, g); } catch (e) {}
        document.querySelectorAll('[data-clickup-rail-group]').forEach(function (b) {
            b.classList.toggle('is-active', b.getAttribute('data-clickup-rail-group') === g);
        });
    };
    // Navegación solo ante un clic real del usuario en un icono module:<slug>.
    document.addEventListener('click', function (e) {
        var b = e.target.closest && e.target.closest('[data-clickup-rail-group^="module:"]');
        if (!b) { return; }
        var slug = b.getAttribute('data-clickup-rail-group').slice(7);
        var a = document.querySelector('a[data-module-root="' + slug + '"][hx-get]');
        if (a) { a.click(); }
    });
})();
</script>
