const assert = require('assert');
const fs = require('fs');
const path = require('path');
const { JSDOM } = require('jsdom');

const rootPath = path.resolve(__dirname, '..');
const viewSource = fs.readFileSync(path.join(rootPath, 'modules/energia/views/tarifas.php'), 'utf8');
const saveSource = fs.readFileSync(path.join(rootPath, 'modules/energia/actions/save_tarifa.php'), 'utf8');
const scriptMatch = viewSource.match(/<script data-fragment-script="energia-tarifas-modal-init">([\s\S]*?)<\/script>/);

assert(scriptMatch, 'Tarifas debe conservar un inicializador de fragmento ejecutable.');
assert(viewSource.includes("if ($detailSupply === 'electricidad')"));
assert(viewSource.includes("elseif ($detailSupply === 'gas')"));

const dom = new JSDOM(`<!doctype html><html><body>
  <div id="energia-tarifas-root">
    <div id="energia-tariff-modal">
    <form data-energia-tariff-form="1">
      <label>Suministro<select name="tipo_suministro">
        <option value="electricidad">Electricidad</option>
        <option value="gas">Gas</option>
        <option value="fibra" selected>Fibra</option>
      </select></label>
      <label>Periodos<input name="num_periodos" value="1"></label>
      <div data-core-pines-tabs="1">
        <div role="tablist">
          <button type="button" data-core-pines-tab-trigger="1" aria-controls="tarifa-panel-precios" aria-selected="true" class="is-active">Electricidad</button>
          <button type="button" data-core-pines-tab-trigger="1" aria-controls="tarifa-panel-gas" aria-selected="false">Gas</button>
          <button type="button" data-core-pines-tab-trigger="1" aria-controls="tarifa-panel-condiciones" aria-selected="false">Condiciones</button>
          <button type="button" data-core-pines-tab-trigger="1" aria-controls="tarifa-panel-datos" aria-selected="false">Datos avanzados</button>
        </div>
        <section id="tarifa-panel-precios" data-core-pines-tabs-panel="1"><label>PE1<input name="pe1"></label></section>
        <section id="tarifa-panel-gas" data-core-pines-tabs-panel="1" hidden><label>Gas<input name="gas_termino_fijo"></label></section>
        <section id="tarifa-panel-condiciones" data-core-pines-tabs-panel="1" hidden>
          <label>Tipo tarifa<select name="tipo_tarifa"><option value="electricidad">Electricidad</option></select></label>
          <label>Terminalización<input name="terminalizacion"></label>
          <label>Liquidación<input name="tipo_liquidacion_mwh"></label>
          <label>Precio energía<input name="precio_termino_energia"></label>
          <label>Precio potencia<input name="precio_termino_potencia"></label>
          <label>Indexada<input type="checkbox" name="indexada_mercado"></label>
          <label>Discriminación<input type="checkbox" name="discriminacion_horaria"></label>
          <label>Valor<input name="valor"></label>
        </section>
        <section id="tarifa-panel-datos" data-core-pines-tabs-panel="1" hidden><textarea name="condiciones_json"></textarea></section>
      </div>
    </form>
    </div>
  </div>
</body></html>`, { runScripts: 'outside-only' });

const { window } = dom;
window.CorePines = {
  activateTab(trigger) {
    const tabs = trigger.closest('[data-core-pines-tabs="1"]');
    tabs.querySelectorAll('[data-core-pines-tab-trigger="1"]').forEach((candidate) => {
      const active = candidate === trigger;
      candidate.setAttribute('aria-selected', active ? 'true' : 'false');
      candidate.classList.toggle('is-active', active);
      const panel = window.document.getElementById(candidate.getAttribute('aria-controls'));
      if (panel) panel.hidden = !active;
    });
  },
  mountTabs() {},
  openModal() {}
};

window.eval(scriptMatch[1]);

const document = window.document;
const form = document.querySelector('[data-energia-tariff-form="1"]');
const supply = form.elements.namedItem('tipo_suministro');
const electricityTab = form.querySelector('[aria-controls$="-panel-precios"]');
const gasTab = form.querySelector('[aria-controls$="-panel-gas"]');
const conditionsTab = form.querySelector('[aria-controls$="-panel-condiciones"]');

window.document.body.appendChild(document.getElementById('energia-tariff-modal'));

assert.strictEqual(electricityTab.hidden, true, 'Fibra no debe mostrar ajustes de electricidad.');
assert.strictEqual(gasTab.hidden, true, 'Fibra no debe mostrar ajustes de gas.');
assert.strictEqual(conditionsTab.getAttribute('aria-selected'), 'true', 'Un suministro no energético debe abrir Condiciones.');
assert.strictEqual(form.elements.namedItem('pe1').disabled, true);
assert.strictEqual(form.elements.namedItem('gas_termino_fijo').disabled, true);
assert.strictEqual(form.elements.namedItem('tipo_tarifa').disabled, true);
assert.strictEqual(form.elements.namedItem('num_periodos').disabled, true);
assert.strictEqual(form.elements.namedItem('valor').disabled, false, 'El valor comercial sigue siendo una condición general.');
assert.strictEqual(form.elements.namedItem('condiciones_json').disabled, false, 'Los datos avanzados siguen disponibles para cualquier suministro.');

supply.value = 'electricidad';
supply.dispatchEvent(new window.Event('change', { bubbles: true }));
assert.strictEqual(electricityTab.hidden, false);
assert.strictEqual(gasTab.hidden, true);
assert.strictEqual(electricityTab.getAttribute('aria-selected'), 'true');
assert.strictEqual(form.elements.namedItem('pe1').disabled, false);
assert.strictEqual(form.elements.namedItem('gas_termino_fijo').disabled, true);
assert.strictEqual(form.elements.namedItem('tipo_tarifa').disabled, false);

supply.value = 'gas';
supply.dispatchEvent(new window.Event('change', { bubbles: true }));
assert.strictEqual(electricityTab.hidden, true);
assert.strictEqual(gasTab.hidden, false);
assert.strictEqual(gasTab.getAttribute('aria-selected'), 'true');
assert.strictEqual(form.elements.namedItem('pe1').disabled, true);
assert.strictEqual(form.elements.namedItem('gas_termino_fijo').disabled, false);

assert(saveSource.includes("$legacyValues[$field] = $supplyType === 'electricidad'"));
assert(saveSource.includes("$legacyValues[$field] = $supplyType === 'gas'"));
assert(saveSource.includes(": $supplyType;"), 'Un suministro no energético debe conservar su tipo y neutralizar el legado energético.');

console.log('energia_tariff_supply_ui_test: OK');
