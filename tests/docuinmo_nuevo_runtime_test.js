const fs = require('fs');
const path = require('path');
const { JSDOM } = require('jsdom');

const root = path.resolve(__dirname, '..');
const view = fs.readFileSync(path.join(root, 'modules/docuinmo/views/nuevo.php'), 'utf8');
const match = view.match(/<script data-fragment-script="docuinmo-nuevo-phases">([\s\S]*?)<\/script>/);
if (!match) throw new Error('No se encuentra el script de fases del formulario.');

const dom = new JSDOM(`<!doctype html><body>
  <div data-module-root="docuinmo">
    <form id="new-expediente">
      <select id="di-nuevo-op" name="operacion_tipo" data-core-select>
        <option value="COMPRA" selected>Compra</option>
        <option value="VENTA">Venta</option>
      </select>
      <select id="di-nuevo-phase" name="current_phase" data-core-select>
        <option value="CAPTACION" selected>Captación</option>
      </select>
      <script type="application/json" id="di-phases-by-op">{"COMPRA":[{"slug":"CAPTACION","label":"Captación"},{"slug":"VISITAS","label":"Visitas"}],"VENTA":[{"slug":"PUBLICACION","label":"Publicación"}]}</script>
    </form>
  </div>
</body>`, { runScripts: 'outside-only', pretendToBeVisual: true, url: 'http://localhost/' });

const { window } = dom;
window.eval(fs.readFileSync(path.join(root, 'assets/js/core-select.js'), 'utf8'));
window.eval(match[1]);

function assert(condition, message) {
  if (!condition) throw new Error(message);
  process.stdout.write(`[PASS] ${message}\n`);
}

const operation = window.document.getElementById('di-nuevo-op');
const phase = window.document.getElementById('di-nuevo-phase');
assert(window.CoreSelect.engineFor(phase) === 'native', 'El selector de fase corto conserva motor nativo de CoreSelect.');
assert(window.CoreSelect.getValue(phase) === 'CAPTACION', 'El flujo inicial conserva la primera fase seleccionada.');

operation.value = 'VENTA';
operation.dispatchEvent(new window.Event('change', { bubbles: true }));
assert(phase.options.length === 1 && phase.options[0].value === 'PUBLICACION', 'Cambiar operación proyecta sólo las fases de su flujo.');
assert(phase.options[0].textContent === 'Publicación' && window.CoreSelect.getValue(phase) === 'PUBLICACION', 'CoreSelect.setOptions conserva valor y etiqueta del catálogo dependiente.');
assert(new window.FormData(window.document.getElementById('new-expediente')).get('current_phase') === 'PUBLICACION', 'FormData envía la fase actual desde el select nativo fuente.');

operation.value = 'COMPRA';
operation.dispatchEvent(new window.Event('change', { bubbles: true }));
assert(phase.options.length === 2 && phase.options[0].value === 'CAPTACION', 'Cambiar de nuevo restaura el conjunto maestro del otro flujo.');
