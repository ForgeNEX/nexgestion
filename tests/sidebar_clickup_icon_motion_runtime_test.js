const assert = require('node:assert/strict');
const fs = require('node:fs');
const { JSDOM } = require('jsdom');

const source = fs.readFileSync('assets/js/core-clickup-sidebar-icon-motion.js', 'utf8');
const dom = new JSDOM('<!doctype html><div id="sidebar-clickup-shell"><a id="item"><svg><path></path></svg></a><a id="dashboard"><svg class="clickup-line-md-icon"><path></path><path data-line-md-fill="1"></path></svg></a></div>', {
    runScripts: 'outside-only'
});
const { window } = dom;
const calls = [];

window.matchMedia = () => ({ matches: false });
window.SVGElement.prototype.getTotalLength = () => 42;
window.SVGElement.prototype.animate = function (frames, options) {
    calls.push({ element: this, frames, options });
    return { cancel() {}, onfinish: null, oncancel: null };
};
window.eval(source);

const item = window.document.getElementById('item');
item.dispatchEvent(new window.MouseEvent('pointerover', { bubbles: true }));
assert.equal(calls.length, 1, 'Un icono estándar se anima al entrar con puntero.');
assert.equal(calls[0].frames[0].strokeDashoffset, '42', 'La animación usa la longitud real del trazo.');
assert.equal(calls[0].options.duration, 420, 'La duración del trazado es estable.');

const dashboard = window.document.getElementById('dashboard');
dashboard.dispatchEvent(new window.FocusEvent('focusin', { bubbles: true }));
assert.equal(calls.length, 1, 'Line MD no depende de Web Animations para construir el icono.');
assert.equal(dashboard.querySelector('svg').classList.contains('is-drawing'), false, 'Line MD no necesita clases efímeras de JavaScript.');

console.log('sidebar_clickup_icon_motion_runtime_test: OK');
