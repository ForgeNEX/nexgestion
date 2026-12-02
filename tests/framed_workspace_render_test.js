import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const runtimeCss = fs.readFileSync(path.join(root, 'assets/css/theme-runtime-v2.css'), 'utf8');
const shellCss = fs.readFileSync(path.join(root, 'assets/css/crm-compact-base.css'), 'utf8');
const adminSource = fs.readFileSync(path.join(root, 'admin.php'), 'utf8');
const sidebarSource = fs.readFileSync(path.join(root, 'views/sidebar_clickup.php'), 'utf8');
const sidebarCss = sidebarSource.match(/<style>([\s\S]*?)<\/style>/)?.[1];
assert.ok(sidebarCss, 'El sidebar conserva su hoja de estilos embebida');
const promoMarkup = adminSource.match(/<div class="workspace-promo">([\s\S]*?)<\/div>/)?.[1];
assert.ok(promoMarkup, 'La topbar contiene una superficie promocional');
assert.match(promoMarkup, /\$workspace_promo_items/, 'La cápsula renderiza mensajes funcionales variables');
assert.match(adminSource, /PostalWeatherService::forBusiness/, 'El clima usa el código postal del negocio');
assert.doesNotMatch(promoMarkup, /\bhx-get=/, 'Los mensajes no navegan por rutas provisionales');
const chromium = [
  process.env.CHROMIUM_BIN,
  '/usr/local/bin/chromium',
  '/usr/bin/chromium',
  '/usr/bin/chromium-browser',
  '/usr/bin/google-chrome',
].filter(Boolean).find((candidate) => {
  try {
    fs.accessSync(candidate, fs.constants.X_OK);
    return true;
  } catch {
    return false;
  }
});
if (!chromium) {
  console.log('framed_workspace_render_test: SKIPPED (Chromium no disponible)');
  process.exit(0);
}

const resolveToken = (theme, token, seen = new Set()) => {
  assert.ok(!seen.has(token), `Referencia circular: ${token}`);
  seen.add(token);
  const value = token.split('.').reduce((node, key) => node?.[key], theme.tokens);
  assert.equal(typeof value, 'string', `Falta ${token}`);
  const reference = value.match(/^\{([\w.]+)\}$/);
  return reference ? resolveToken(theme, reference[1], seen) : value;
};

const tmp = fs.mkdtempSync(path.join(os.tmpdir(), 'nxg-framed-shell-'));

function probe({ appearance, expanded, recipe = 'framed-workspace', contrast = false, reducedMotion = false, width = 1280, timeMs = 0, opening = false }) {
  const theme = JSON.parse(fs.readFileSync(path.join(root, `themes/nexo-foundation${appearance === 'dark' ? '-dark' : ''}.json`), 'utf8'));
  if (recipe === 'framed-workspace') {
    assert.equal(theme.tokens.layout.shell, recipe, `El tema ${appearance} opta por la receta del marco`);
  }
  const tokens = [
    'semantic.navigation.background', 'semantic.navigation.content',
    'semantic.navigation.muted', 'semantic.navigation.divider',
    'semantic.surface.canvas', 'semantic.surface.card',
    'semantic.content.primary', 'semantic.content.secondary', 'semantic.content.inverse',
    'semantic.action.primary',
  ];
  const vars = tokens.map((token) => `--ds-${token.replaceAll('.', '-')}:${resolveToken(theme, token)};`).join('');
  const html = `<!doctype html><html data-ds-v2="1" data-ds-layout-shell="${recipe}" data-ds-appearance="${appearance}" data-sidebar-expanded="${expanded ? '1' : '0'}"><head><meta charset="utf-8"><style>
    :root { ${vars} --sidebar-clickup-bg:${resolveToken(theme, 'semantic.navigation.background')}; --ds-primitive-spacing-md:16px; --ds-primitive-rounded-xl:16px; --ds-component-topbar-height:44px; --ds-component-topbar-background:${resolveToken(theme, 'semantic.surface.card')}; --ds-component-topbar-content:${resolveToken(theme, 'semantic.content.primary')}; --ds-component-topbar-border:${resolveToken(theme, 'semantic.navigation.divider')}; }
    *, *::before, *::after { box-sizing:border-box; }
    body { margin:0; overflow:hidden; }
    #app-shell { display:flex; height:100dvh; overflow:visible; }
    #sidebar-clickup-shell { display:flex; flex:none; height:100%; width:var(--sidebar-clickup-collapsed-width); transition:width .18s cubic-bezier(.16,1,.3,1); }
    #sidebar-clickup-shell.is-expanded { width:var(--sidebar-clickup-expanded-width); }
    .clickup-shell { display:flex; flex:none; flex-direction:column; height:100%; width:var(--sidebar-clickup-rail-width); }
    #workspace-main { display:flex; flex:1; flex-direction:column; min-width:0; position:relative; }
    #workspace-header { display:flex; flex:none; align-items:center; justify-content:space-between; min-height:var(--nxg-topbar-height); }
    #main-content { flex:1; overflow-y:auto; padding:var(--nxg-canvas-padding); }
    .crm-brand-logo { width:32px; height:32px; background:#3568d4; }
    ::-webkit-scrollbar { width:4px; }
    ::-webkit-scrollbar-track { background:#f8fafc; }
    ::-webkit-scrollbar-thumb { background:#3568d4; }
    @media(max-width:1023px) { #sidebar-clickup-shell, #workspace-header { display:none; } }
    </style><style>${runtimeCss}</style><style>${shellCss}</style><style>${sidebarCss}</style></head>
    <body class="${contrast ? 'a11y-high-contrast' : ''}"><div id="app-shell">
      <div id="sidebar-clickup-shell" class="${expanded ? 'is-expanded' : ''}">
        <aside class="clickup-shell"><div class="clickup-shell__top"><span class="crm-brand-logo crm-brand-logo--sm"></span></div></aside>
        <aside class="clickup-context-panel"><div class="clickup-context-panel__header">Navegación</div></aside>
      </div>
      <main id="workspace-main"><header id="workspace-header">
        <nav class="workspace-context-nav"><span class="workspace-breadcrumb__current">Dashboard</span></nav>
        <div class="workspace-promo"><span class="workspace-promo__messages" aria-hidden="true"><span class="workspace-promo__message">Tu día, en orden</span><span class="workspace-promo__message">Cada cliente cuenta</span><span class="workspace-promo__message">Trabajo en equipo</span></span></div>
        <div class="workspace-topbar-actions"><div class="topbar-utility-icons"><button data-theme-toggle="1">Modo</button><div><button id="notifications-toggle">Avisos</button></div></div><button class="topbar-search-trigger">Buscar</button></div>
      </header><div id="main-content">Contenido<div style="height:1600px"></div></div></main>
    </div><script>
      const rect = (id) => { const r = document.getElementById(id).getBoundingClientRect(); return {x:r.x,y:r.y,width:r.width,height:r.height,right:r.right,bottom:r.bottom}; };
      const style = (id) => { const s = getComputedStyle(document.getElementById(id)); return {background:s.backgroundColor,color:s.color,radius:s.borderTopLeftRadius,bottomRadius:s.borderBottomLeftRadius,rightRadius:s.borderTopRightRadius,display:s.display,scrollbarColor:s.scrollbarColor}; };
      if (${timeMs} > 0) {
        document.querySelectorAll('.workspace-promo__message').forEach((message) => {
          message.getAnimations().forEach((animation) => { animation.currentTime = ${timeMs}; });
        });
      }
      if (${opening}) {
        const shell = document.getElementById('sidebar-clickup-shell');
        const canvas = document.getElementById('main-content');
        shell.getBoundingClientRect();
        document.documentElement.removeAttribute('data-sidebar-expanded');
        shell.classList.add('is-expanded');
        const shellBox = shell.getBoundingClientRect();
        const panelBox = document.querySelector('.clickup-context-panel').getBoundingClientRect();
        document.documentElement.dataset.transitionProbe = encodeURIComponent(JSON.stringify({
          shellRight:shellBox.right, panelRight:panelBox.right,
          radius:parseFloat(getComputedStyle(canvas).borderTopLeftRadius),
          panelWidth:panelBox.width,
        }));
      }
      document.documentElement.dataset.probe = encodeURIComponent(JSON.stringify({
        app:rect('app-shell'), sidebar:rect('sidebar-clickup-shell'), rail:rect('sidebar-clickup-shell'),
        panel:rect('sidebar-clickup-shell'), panelBox:document.querySelector('.clickup-context-panel').getBoundingClientRect().toJSON(),
        panelStyle:{display:getComputedStyle(document.querySelector('.clickup-context-panel')).display,bottomRadius:getComputedStyle(document.querySelector('.clickup-context-panel')).borderBottomLeftRadius},
        header:rect('workspace-header'), canvas:rect('main-content'),
        appStyle:style('app-shell'), headerStyle:style('workspace-header'), canvasStyle:style('main-content'),
        logoBox:document.querySelector('.clickup-shell__top .crm-brand-logo').getBoundingClientRect().toJSON(),
        logoBackground:getComputedStyle(document.querySelector('.clickup-shell__top .crm-brand-logo')).backgroundColor,
        promoDisplay:getComputedStyle(document.querySelector('.workspace-promo')).display,
        promoBackground:getComputedStyle(document.querySelector('.workspace-promo')).backgroundColor,
        promoBox:document.querySelector('.workspace-promo').getBoundingClientRect().toJSON(),
        breadcrumbBox:document.querySelector('.workspace-context-nav').getBoundingClientRect().toJSON(),
        promoAnimation:getComputedStyle(document.querySelector('.workspace-promo__message')).animationName,
        promoOpacities:Array.from(document.querySelectorAll('.workspace-promo__message'), (message) => Number(getComputedStyle(message).opacity)),
        promoVisibilities:Array.from(document.querySelectorAll('.workspace-promo__message'), (message) => getComputedStyle(message).visibility),
        scrollable:document.getElementById('main-content').scrollHeight > document.getElementById('main-content').clientHeight,
        scrollbarTrackMargin:getComputedStyle(document.getElementById('main-content'), '::-webkit-scrollbar-track').marginBlockStart,
        scrollbarThumbColor:getComputedStyle(document.getElementById('main-content'), '::-webkit-scrollbar-thumb').backgroundColor,
        toggleColor:getComputedStyle(document.querySelector('[data-theme-toggle]')).color,
        breadcrumbColor:getComputedStyle(document.querySelector('.workspace-breadcrumb__current')).color,
      }));
    </script></body></html>`;
  const fixture = path.join(tmp, `shell-${appearance}-${expanded}-${recipe}-${contrast}-${width}.html`);
  fs.writeFileSync(fixture, html);
  const chrome = spawnSync(chromium, [
    '--headless', '--no-sandbox', '--disable-gpu', '--disable-dev-shm-usage',
    ...(reducedMotion ? ['--force-prefers-reduced-motion'] : []),
    `--window-size=${width},800`, '--virtual-time-budget=700', '--dump-dom', pathToFileURL(fixture).href,
  ], { encoding: 'utf8', maxBuffer: 8 * 1024 * 1024 });
  assert.equal(chrome.status, 0, chrome.stderr);
  const encoded = chrome.stdout.match(/data-probe="([^"]+)"/)?.[1];
  assert.ok(encoded, 'Chromium devolvió las medidas del shell');
  if (process.env.NXG_FRAMED_SCREENSHOT && appearance === 'light' && expanded && recipe === 'framed-workspace' && !contrast && width === 1600) {
    const screenshot = spawnSync(chromium, [
      '--headless', '--no-sandbox', '--disable-gpu', '--disable-dev-shm-usage',
      `--window-size=${width},800`, `--screenshot=${process.env.NXG_FRAMED_SCREENSHOT}`, pathToFileURL(fixture).href,
    ], { encoding: 'utf8' });
    assert.equal(screenshot.status, 0, screenshot.stderr);
  }
  const result = JSON.parse(decodeURIComponent(encoded));
  if (opening) {
    const transitionEncoded = chrome.stdout.match(/data-transition-probe="([^"]+)"/)?.[1];
    assert.ok(transitionEncoded, 'Chromium devolvió la primera trama de apertura');
    result.opening = JSON.parse(decodeURIComponent(transitionEncoded));
  }
  return result;
}

try {
  for (const appearance of ['light', 'dark']) {
    for (const width of [1600, 1280, 1024]) {
      const open = probe({ appearance, expanded: true, width });
      const closed = probe({ appearance, expanded: false, width });
      assert.equal(open.sidebar.width, 280);
      assert.equal(closed.sidebar.width, 56);
      assert.equal(open.panelStyle.display, 'flex');
      assert.equal(closed.panelStyle.display, 'none');
      assert.equal(open.header.height, 60);
      assert.equal(open.panelBox.y, open.canvas.y);
      assert.equal(closed.canvas.y, open.canvas.y);
      assert.equal(open.canvas.right, open.app.right - 16);
      assert.equal(closed.canvas.right, closed.app.right - 16);
      assert.equal(open.canvas.bottom, open.app.bottom - 16);
      assert.equal(open.canvasStyle.radius, '0px');
      assert.equal(open.canvasStyle.bottomRadius, '0px');
      assert.equal(closed.canvasStyle.radius, '24px');
      assert.equal(open.canvasStyle.rightRadius, '24px');
      assert.equal(open.panelStyle.bottomRadius, '24px');
      assert.equal(open.logoBox.width, 42);
      assert.equal(open.logoBackground, 'rgb(255, 255, 255)');
      assert.ok(open.scrollable);
      assert.equal(open.scrollbarTrackMargin, '24px');
      assert.notEqual(open.scrollbarThumbColor, 'rgb(53, 104, 212)');
      assert.equal(open.canvas.x - closed.canvas.x, 224);
      assert.equal(open.headerStyle.background, open.appStyle.background);
      assert.notEqual(open.canvasStyle.background, open.appStyle.background);
      assert.equal(open.toggleColor, open.breadcrumbColor);
      console.log(`[PASS] ${appearance} ${width}px: marco, topbar, radios y colapso 280→56 px`);
    }
  }

  const legacyRecipe = probe({ appearance: 'light', expanded: true, recipe: 'sidebar' });
  assert.equal(legacyRecipe.header.height, 44);
  assert.equal(legacyRecipe.canvasStyle.radius, '0px');
  assert.equal(legacyRecipe.promoDisplay, 'none');
  console.log('[PASS] Otra receta conserva el shell anterior');

  const wide = probe({ appearance: 'light', expanded: true, width: 1600 });
  assert.equal(wide.promoDisplay, 'flex');
  assert.equal(wide.promoAnimation, 'nxg-frame-promo-cycle');
  assert.notEqual(wide.promoBackground, wide.appStyle.background);
  assert.ok(wide.promoBox.x >= 56 && wide.promoBox.right <= wide.breadcrumbBox.x, 'La promoción ocupa la franja libre sobre el panel');
  const wideClosed = probe({ appearance: 'light', expanded: false, width: 1600 });
  assert.equal(wideClosed.promoBox.x, wide.promoBox.x, 'La promoción no salta al colapsar el sidebar');
  assert.ok(wideClosed.promoBox.right <= wideClosed.breadcrumbBox.x);
  assert.ok(wide.promoOpacities[0] > 0.9 && wide.promoOpacities[1] < 0.1);
  assert.equal(wide.promoVisibilities[0], 'visible');
  assert.equal(wide.promoVisibilities[1], 'hidden');
  const rotated = probe({ appearance: 'light', expanded: true, width: 1600, timeMs: 7000 });
  assert.ok(rotated.promoOpacities[1] > 0.9 && rotated.promoOpacities[0] < 0.1, `El segundo mensaje sustituye al primero tras seis segundos: ${rotated.promoOpacities}`);
  assert.equal(rotated.promoVisibilities[0], 'hidden');
  assert.equal(rotated.promoVisibilities[1], 'visible');
  const compact = probe({ appearance: 'light', expanded: true, width: 1280 });
  assert.equal(compact.promoDisplay, 'flex');
  const still = probe({ appearance: 'light', expanded: true, width: 1600, reducedMotion: true });
  assert.equal(still.promoAnimation, 'none');
  console.log('[PASS] La promoción rota solo cuando la topbar tiene espacio');

  const opening = probe({ appearance: 'light', expanded: false, width: 1600, opening: true });
  assert.ok(opening.opening.panelRight <= opening.opening.shellRight + 1,
    `El panel no sobresale de su contenedor al abrir: ${JSON.stringify(opening.opening)}`);
  assert.ok(opening.opening.radius > 0,
    `El lienzo no pierde su radio de golpe en la primera trama: ${JSON.stringify(opening.opening)}`);
  console.log('[PASS] Apertura sin panel solapado ni esquina cuadrada instantánea');

  const mobile = probe({ appearance: 'light', expanded: false, width: 390 });
  assert.equal(mobile.canvasStyle.radius, '0px');
  console.log('[PASS] Por debajo de 1024 px no se aplica el marco de escritorio');

  const highContrast = probe({ appearance: 'light', expanded: true, contrast: true });
  assert.equal(highContrast.headerStyle.background, 'rgb(255, 255, 255)');
  assert.equal(highContrast.toggleColor, 'rgb(5, 5, 5)');
  console.log('[PASS] Alto contraste conserva fondo claro y controles oscuros');
} finally {
  fs.rmSync(tmp, { recursive: true, force: true });
}
