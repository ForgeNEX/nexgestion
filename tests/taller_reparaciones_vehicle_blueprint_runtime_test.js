const assert = require('assert');
const fs = require('fs');
const path = require('path');
const { JSDOM } = require('jsdom');

const root = path.resolve(__dirname, '..');
const bundle = fs.readFileSync(path.join(root, 'modules/taller_reparaciones/assets/js/vehicle_3d.bundle.js'), 'utf8');
const dom = new JSDOM(`<!doctype html><html><body>
  <section id="vehicle-map" data-tr-vehicle-map="1" data-vehicle-body-color="#123456">
    <script type="application/json" data-vehicle-findings>[{"component_key":"engine","status":"open","severity":"high"}]</script>
    <canvas data-vehicle-canvas></canvas>
    <div data-vehicle-fallback hidden></div>
    <button type="button" data-vehicle-reset>Restablecer</button>
  </section>
</body></html>`, { runScripts: 'outside-only', pretendToBeVisual: true });

const { window } = dom;
const context = {
  strokeStyles: [],
  fillStyles: [],
  setTransform() {},
  clearRect() {},
  fillRect() {},
  beginPath() {},
  moveTo() {},
  lineTo() {},
  arcTo() {},
  arc() {},
  closePath() {},
  fill() {},
  stroke() {},
  fillText() {},
  save() {},
  restore() {},
  setLineDash() {},
  set strokeStyle(value) { this.strokeStyles.push(value); },
  set fillStyle(value) { this.fillStyles.push(value); },
};
window.HTMLCanvasElement.prototype.getContext = () => context;
window.HTMLCanvasElement.prototype.getBoundingClientRect = () => ({ left: 0, top: 0, width: 600, height: 600 });
window.eval(bundle);

const vehicleRoot = window.document.getElementById('vehicle-map');
const instances = window.TallerVehiculo3D.mountAll(vehicleRoot);
assert.strictEqual(instances.length, 1, 'El bundle monta un blueprint por raíz de vehículo.');
assert.ok(context.strokeStyles.includes('#dc2626'), 'Una zona con incidencia abierta se dibuja en rojo.');
assert.ok(context.strokeStyles.includes('#16a34a'), 'Las zonas sin incidencias abiertas se dibujan en verde.');

vehicleRoot.querySelector('[data-vehicle-canvas]').dispatchEvent(new window.MouseEvent('click', {
  bubbles: true,
  clientX: 300,
  clientY: 80,
}));
assert.strictEqual(vehicleRoot.dataset.vehicleActiveComponent || '', '', 'Pulsar el canvas no cambia la selección activa.');

instances[0].selectComponent('engine');
assert.strictEqual(vehicleRoot.dataset.vehicleActiveComponent, 'engine', 'El blueprint conserva la zona seleccionada.');
instances[0].resetView();
assert.strictEqual(vehicleRoot.dataset.vehicleActiveComponent, '', 'Restablecer limpia la zona seleccionada.');
instances[0].destroy();

console.log('taller_reparaciones_vehicle_blueprint_runtime_test: OK');
