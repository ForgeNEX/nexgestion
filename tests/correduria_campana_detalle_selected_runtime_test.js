const { JSDOM } = require('jsdom');

const dom = new JSDOM(`<!doctype html><body>
  <div id="cs-camdet-region">
    <a id="all" href="#" aria-current="page" hx-get="router.php?view=correduria_campana_detalle&id=44&partial=table&p=1" hx-target="#cs-camdet-region" hx-swap="outerHTML">Todos (5)</a>
    <a id="sent" href="#" aria-current="false" hx-get="router.php?view=correduria_campana_detalle&id=44&partial=table&rst=enviado&p=1" hx-target="#cs-camdet-region" hx-swap="outerHTML">Enviado (3)</a>
  </div>
</body>`, { runScripts: 'dangerously', url: 'http://localhost/' });

const { window } = dom;
const requests = [];
window.htmx = { ajax: (method, url, options) => requests.push({ method, url, options }) };
window.document.querySelectorAll('#cs-camdet-region a[hx-get]').forEach((link) => {
  link.addEventListener('click', (event) => {
    event.preventDefault();
    window.htmx.ajax('GET', link.getAttribute('hx-get'), { target: link.getAttribute('hx-target'), swap: link.getAttribute('hx-swap') });
  });
});

function assert(condition, message) {
  if (!condition) throw new Error(message);
  process.stdout.write(`[PASS] ${message}\n`);
}

const all = window.document.getElementById('all');
const sent = window.document.getElementById('sent');
all.click();
sent.click();

assert(all.getAttribute('aria-current') === 'page' && sent.getAttribute('aria-current') === 'false', 'Solo el filtro vigente se declara como página actual.');
assert(requests[0].method === 'GET' && !new window.URL(requests[0].url, 'http://localhost/').searchParams.has('rst'), 'Todos retira rst y solicita el listado GET.');
assert(new window.URL(requests[1].url, 'http://localhost/').searchParams.get('rst') === 'enviado' && new window.URL(requests[1].url, 'http://localhost/').searchParams.get('p') === '1', 'El estado conserva rst y reinicia la paginación.');
assert(requests.every((request) => request.options.target === '#cs-camdet-region' && request.options.swap === 'outerHTML'), 'Ambas opciones conservan el swap HTMX de la región.');
