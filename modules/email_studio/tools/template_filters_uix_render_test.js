const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const fs = require('node:fs');
const path = require('node:path');
const { JSDOM } = require('jsdom');

const root = path.resolve(__dirname, '../../..');
const view = fs.readFileSync(path.join(__dirname, '../views/templates.php'), 'utf8');
const start = view.indexOf('<!-- Category filter -->');
const end = view.indexOf('<!-- ═══════════ STATS ROW ═══════════ -->', start);
assert.ok(start >= 0 && end > start, 'Se encuentra el fragmento real de los seis filtros.');
const helperPath = path.join(root, 'helpers.php').replace(/\\/g, '/');
const phpSetup = `require ${JSON.stringify(helperPath)};
$search = 'Oferta Norte';
$filterCategory = 'evento';
$filterMode = 'brand';
$filterSort = 'asc';
$categoryLabels = ['newsletter' => 'Newsletter', 'promocion' => 'Promoción', 'bienvenida' => 'Bienvenida', 'evento' => 'Evento', 'otro' => 'Otro'];
$modeLabels = ['brand' => 'Marca', 'url' => 'URL', 'image' => 'Imagen'];
?>`;
const markup = execFileSync('php', ['-r', `${phpSetup}${view.slice(start, end)}`], { encoding: 'utf8' });
const dom = new JSDOM(`<!doctype html><body><div id="filter-root">${markup}</div></body>`, { url: 'http://localhost/admin.php?view=email_studio_templates' });
const { document } = dom.window;

function group(label) {
  const title = Array.from(document.querySelectorAll('#filter-root span')).find((span) => span.textContent.trim() === `${label}:`);
  assert.ok(title, `Se encuentra el grupo ${label}.`);
  return title.parentElement;
}

function assertOneCurrent(links, activeLabel, message) {
  const current = links.filter((link) => link.getAttribute('aria-current') === 'page');
  assert.equal(current.length, 1, message);
  assert.equal(current[0].textContent.trim(), activeLabel);
  assert.ok(links.every((link) => link.classList.contains('ui-selectable') && link.classList.contains('ui-selectable--chip')));
  assert.ok(links.every((link) => ['page', 'false'].includes(link.getAttribute('aria-current'))));
}

const categoryLinks = Array.from(group('Categoría').querySelectorAll('a'));
const modeLinks = Array.from(group('Modo').querySelectorAll('a'));
const sortLinks = Array.from(group('Orden').querySelectorAll('a'));

assert.equal(categoryLinks.length, 6);
assert.equal(modeLinks.length, 4);
assert.equal(sortLinks.length, 2);
assertOneCurrent(categoryLinks, 'Evento', 'El filtro de categoría anuncia una sola ubicación actual.');
assertOneCurrent(modeLinks, 'Marca', 'El filtro de modo anuncia una sola ubicación actual.');
assertOneCurrent(sortLinks, 'Más antiguas', 'El filtro de orden anuncia una sola ubicación actual.');

const activeCategory = categoryLinks.find((link) => link.getAttribute('aria-current') === 'page');
assert.equal(activeCategory.getAttribute('href'), '?cat=evento&q=Oferta+Norte&mode=brand&sort=asc');
assert.equal(activeCategory.getAttribute('hx-get'), 'router.php?view=email_studio_templates&cat=evento&q=Oferta+Norte&mode=brand&sort=asc');
assert.equal(categoryLinks.find((link) => link.textContent.trim() === 'Todas').getAttribute('href'), '?q=Oferta+Norte&mode=brand&sort=asc');
assert.ok([...categoryLinks, ...modeLinks, ...sortLinks].every((link) => link.getAttribute('hx-target') === '#main-content'));
assert.equal(modeLinks.find((link) => link.textContent.trim() === 'Marca').getAttribute('hx-get'), 'router.php?view=email_studio_templates&mode=brand&cat=evento&q=Oferta+Norte&sort=asc');
assert.equal(sortLinks.find((link) => link.textContent.trim() === 'Más antiguas').getAttribute('hx-get'), 'router.php?view=email_studio_templates&sort=asc&cat=evento&mode=brand&q=Oferta+Norte');

process.stdout.write('OK: filtros de galería usan CoreSelectable y conservan URLs, HTMX y query actual.\n');
dom.window.close();
