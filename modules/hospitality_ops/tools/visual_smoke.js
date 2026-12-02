const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const fs = require('node:fs');
const path = require('node:path');
const { chromium } = require('playwright');

const root = path.resolve(__dirname, '../../..');
const renderView = (view, tab = '', openCreate = false) => execFileSync('php', [
  path.join(root, 'modules/hospitality_ops/tools/view_render_contract_test.php'),
], {
  cwd: root,
  env: {
    ...process.env,
    HOSPITALITY_OPS_RENDER_VIEW: view,
    HOSPITALITY_OPS_ACCESS_TAB: tab,
    HOSPITALITY_OPS_RENDER_OPEN_CREATE: openCreate ? '1' : '',
  },
  encoding: 'utf8',
});

const shellCss = [
  fs.readFileSync(path.join(root, 'assets/css/compiled.css'), 'utf8'),
  fs.readFileSync(path.join(root, 'assets/css/core-pines.css'), 'utf8'),
  fs.readFileSync(path.join(root, 'assets/css/theme-runtime-v2.css'), 'utf8'),
].join('\n');

const run = async () => {
  const browser = await chromium.launch({ headless: true });
  try {
    const page = await browser.newPage({ viewport: { width: 1440, height: 1100 } });
    const renderShell = async (fragment) => {
      await page.setContent(`<!doctype html><html data-ds-v2="1"><head><style>${shellCss}</style></head><body style="background:#f7faf8"><main id="main-content" style="max-width:1440px;margin:0 auto;padding:32px">${fragment}</main></body></html>`);
    };

    await renderShell(renderView('habitaciones'));
    assert.equal(await page.locator('[data-hospitality-section-nav="1"]').count(), 1);
    assert.equal(await page.getByRole('link', { name: 'Alojamiento y habitaciones' }).getAttribute('aria-current'), 'page');
    assert.equal(await page.evaluate(() => document.body.scrollWidth <= document.body.clientWidth), true);
    await page.screenshot({ path: '/tmp/hospitality_ops_habitaciones.png', fullPage: true });

    await renderShell(renderView('accesos', 'cerraduras'));
    assert.equal(await page.getByRole('link', { name: 'Cerraduras' }).getAttribute('aria-current'), 'page');
    assert.equal(await page.getByRole('heading', { name: 'Dispositivos' }).count(), 1);
    assert.equal(await page.getByPlaceholder('Client ID').count(), 0);
    await page.screenshot({ path: '/tmp/hospitality_ops_accesos_cerraduras.png', fullPage: true });

    await renderShell(renderView('estancias', '', true));
    const workspace = page.locator('[data-hospitality-reservation-workspace="1"]');
    assert.equal(await workspace.count(), 1);
    assert.equal(await page.locator('[data-core-pines-modal-root="1"]').count(), 0);
    assert.equal(await page.getByText('Reservas registradas', { exact: true }).count(), 0);
    assert.equal(await page.locator('[data-hospitality-reservation-calendar-assistant="1"]').count(), 1);
    assert.equal(await page.evaluate(() => {
      const grid = document.querySelector('.hospitality-reservation-workspace-grid');
      return grid ? getComputedStyle(grid).gridTemplateColumns.split(' ').length >= 2 : false;
    }), true);
    const newClientLink = page.getByRole('link', { name: 'Nuevo cliente' });
    assert.equal(await newClientLink.count(), 1);
    assert.match(String(await newClientLink.getAttribute('data-client-contextual-url')), /view=clientes.*contextual_create=1/);
    assert.equal(await page.evaluate(() => document.body.scrollWidth <= document.body.clientWidth), true);
    await page.screenshot({ path: '/tmp/hospitality_ops_nueva_reserva.png', fullPage: true });

    console.log('hospitality_ops_visual_smoke: OK');
    console.log('/tmp/hospitality_ops_habitaciones.png');
    console.log('/tmp/hospitality_ops_accesos_cerraduras.png');
    console.log('/tmp/hospitality_ops_nueva_reserva.png');
  } finally {
    await browser.close();
  }
};

run().catch((error) => {
  console.error(error);
  process.exitCode = 1;
});
