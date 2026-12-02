const fs = require('fs');
const path = require('path');
const { JSDOM } = require('jsdom');

const root = path.resolve(__dirname, '..');
const source = fs.readFileSync(path.join(root, 'modules/correduria_seguros/views/informes.php'), 'utf8');
const script = source.match(/<script data-fragment-script="cs-informes">([\s\S]*?)<\/script>/);
if (!script) throw new Error('No se encontró el script de Informes.');

const dom = new JSDOM('<!doctype html><body></body>', {
  runScripts: 'dangerously',
  pretendToBeVisual: true,
  url: 'http://localhost/router.php?view=correduria_informes&rep=tasa_renovacion&periodo=custom&from=2026-01-01&to=2026-06-30'
});
const { window } = dom;
window.csPost = (url, data, callback) => {
  window.lastSchedulePost = { url, data };
  callback({ ok: true });
};
window.lucide = { createIcons: () => {} };
window.eval(fs.readFileSync(path.join(root, 'assets/js/core-select.js'), 'utf8'));
const renderedScript = script[1].replace(/<\?=[^?]*\?>/g, 'ui-runtime-class');
window.eval(renderedScript);

function assert(condition, message) {
  if (!condition) throw new Error(message);
  process.stdout.write(`[PASS] ${message}\n`);
}

(async () => {
  window.csRepSchedule();
  const wrap = window.document.getElementById('cs-rep-sched-overlay');
  await window.CoreSelect.mount(wrap);
  const frequency = window.document.getElementById('cs-sched-freq');
  const format = window.document.getElementById('cs-sched-format');
  const recipients = window.document.getElementById('cs-sched-email');
  assert(frequency.dataset.coreSelectMounted === '1' && format.dataset.coreSelectMounted === '1', 'El modal dinámico monta CoreSelect al insertarse en el documento.');

  frequency.value = 'semanal';
  recipients.value = 'equipo@example.test';
  format.value = 'xls';
  wrap.querySelector('[data-ok]').click();
  assert(window.lastSchedulePost.url.includes('action=rep_schedule'), 'El botón conserva rep_schedule.');
  assert(window.lastSchedulePost.data.rep === 'tasa_renovacion' && window.lastSchedulePost.data.periodo === 'custom', 'El envío conserva el informe y periodo activos de la URL.');
  assert(window.lastSchedulePost.data.frequency === 'semanal' && window.lastSchedulePost.data.recipients === 'equipo@example.test' && window.lastSchedulePost.data.format === 'xls', 'El envío conserva frecuencia, destinatarios y formato elegidos.');
})().catch((error) => {
  process.stderr.write(`${error.stack || error}\n`);
  process.exitCode = 1;
});
