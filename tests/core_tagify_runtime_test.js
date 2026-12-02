const assert = require('assert');
const fs = require('fs');
const path = require('path');
const { JSDOM } = require('jsdom');

const root = path.resolve(__dirname, '..');
const source = fs.readFileSync(path.join(root, 'assets/js/core-tagify.js'), 'utf8');
const dom = new JSDOM('<!doctype html><html><body><input id="tags" value="Cliente activo, Renovación"></body></html>', {
  runScripts: 'outside-only'
});
const { window } = dom;

class FakeTagify {
  constructor(input, options) {
    this.input = input;
    this.options = options;
    this.added = [];
    input.value = '[{"value":"Cliente activo"},{"value":"Renovación"}]';
  }

  removeAllTags() {
    this.added = [];
  }

  addTags(tags) {
    this.added = tags;
  }
}

window.Tagify = FakeTagify;
window.eval(source);

const input = window.document.getElementById('tags');
const instance = window.CoreTagify.initInput(input, {
  whitelist: ['Cliente activo', 'Renovación', 'Seguimiento'],
  dropdownEnabled: 0
});

assert.deepStrictEqual(
  Array.from(instance.added),
  ['Cliente activo', 'Renovación'],
  'CoreTagify debe capturar el CSV inicial antes de que Tagify transforme el input a JSON.'
);
assert.strictEqual(
  instance.options.dropdown.enabled,
  0,
  'CoreTagify debe respetar dropdownEnabled=0.'
);
assert.strictEqual(
  window.CoreTagify.initInput(input, {}),
  instance,
  'El montaje repetido debe reutilizar la instancia existente.'
);

console.log('core_tagify_runtime_test: OK');
