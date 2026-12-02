/**
 * El refresco del sidebar no puede destruir el componente Alpine del shell.
 *
 * Origen (2026-09, lote «panel del CRM base»). Un modulo externo registro un
 * gancho GLOBAL, patron corriente para evitar efectos huerfanos:
 *
 *     document.addEventListener('htmx:beforeSwap', e => {
 *       const t = e.detail.target;
 *       if (t.matches('[x-data]')) Alpine.destroyTree(t);
 *       t.querySelectorAll('[x-data]').forEach(el => Alpine.destroyTree(el));
 *     });
 *
 * Mientras el refresco apunto a #sidebar-clickup-shell -el nodo que guarda
 * sidebarGroup, setSidebarGroup() y el :class que proyecta .is-expanded-, cada
 * navegacion lo desmontaba: htmx repoblaba el interior, Alpine montaba los
 * hijos nuevos, pero el envoltorio se quedaba sin efectos. El lateral se
 * colapsaba y no volvia a abrirse en toda la sesion; solo recargando.
 *
 * El core no puede impedir que un tercero registre ese gancho. Lo que si puede
 * es no darle un objetivo con estado: el swap apunta a una capa vacia,
 * #sidebar-clickup-surface. Este test lo comprueba con el Alpine real y su
 * destroyTree real, no con un doble.
 */

const fs = require('fs');
const path = require('path');
const { JSDOM } = require('jsdom');

const alpineSource = fs.readFileSync(
  path.join(__dirname, '..', 'assets', 'vendor', 'alpine', 'alpine.min.js'),
  'utf8'
);

let failures = 0;
const assert = (ok, message) => {
  if (!ok) { failures++; console.log(`[FAIL] ${message}`); return; }
  console.log(`[PASS] ${message}`);
};

const RAIL = '<button type="button" data-clickup-rail-group="crm" @click="setSidebarGroup(\'crm\')"></button>';

const build = () => {
  const dom = new JSDOM(`<!doctype html>
<html><body x-data="{
  sidebarExpanded: true,
  toggleSidebarExpanded() { this.sidebarExpanded = !this.sidebarExpanded; }
}">
  <div id="sidebar-clickup-shell"
       x-data="{
          sidebarGroup: '',
          railGroups() {
            return Array.from(document.querySelectorAll('#sidebar-clickup-shell [data-clickup-rail-group]'))
              .map((el) => String(el.getAttribute('data-clickup-rail-group') || ''))
              .filter((id) => id !== '');
          },
          resolvedSidebarGroup() {
            const groups = this.railGroups();
            if (groups.length === 0) return '';
            return groups.includes(this.sidebarGroup) ? this.sidebarGroup : groups[0];
          },
          isSidebarGroup(id) { return this.resolvedSidebarGroup() === String(id || ''); },
          setSidebarGroup(id) {
            this.sidebarGroup = String(id || '');
            if (!this.sidebarExpanded) { this.toggleSidebarExpanded(); }
          }
       }"
       :class="sidebarExpanded ? 'is-expanded' : ''">
    <div id="sidebar-clickup-surface">${RAIL}</div>
  </div>
</body></html>`, { runScripts: 'outside-only', pretendToBeVisual: true, url: 'http://localhost/admin.php' });
  dom.window.eval(alpineSource);
  return dom.window;
};

const settle = (window) => new Promise((resolve) => window.setTimeout(resolve, 0));

// El gancho del tercero, copiado tal cual en su comportamiento.
const thirdPartyBeforeSwap = (window, target) => {
  const A = window.Alpine;
  if (target.matches && target.matches('[x-data]')) { try { A.destroyTree(target); } catch (_) {} }
  target.querySelectorAll('[x-data]').forEach((el) => { try { A.destroyTree(el); } catch (_) {} });
};

(async () => {
  // --- 1. Con la capa sin estado como objetivo, el shell sobrevive. ---
  {
    const window = build();
    await settle(window);
    const shell = window.document.getElementById('sidebar-clickup-shell');
    const surface = window.document.getElementById('sidebar-clickup-surface');
    assert(shell.classList.contains('is-expanded'), 'Arranque: el shell proyecta .is-expanded.');

    thirdPartyBeforeSwap(window, surface);
    surface.innerHTML = RAIL;              // el swap de htmx
    await settle(window);

    const body = window.document.body._x_dataStack[0];
    body.sidebarExpanded = false;
    await settle(window);
    const collapsed = !shell.classList.contains('is-expanded');
    body.sidebarExpanded = true;
    await settle(window);
    const reopened = shell.classList.contains('is-expanded');

    assert(collapsed && reopened, 'Tras el refresco, el shell sigue proyectando el estado en los dos sentidos.');

    let clickWorks = false;
    try {
      body.sidebarExpanded = false;
      await settle(window);
      window.document.querySelector('[data-clickup-rail-group]').click();
      await settle(window);
      clickWorks = shell.classList.contains('is-expanded');
    } catch (_) {}
    assert(clickWorks, 'Tras el refresco, pulsar el area del rail vuelve a abrir el panel.');
  }

  // --- 2. DETECCION DE DANO: con el shell como objetivo, se pierde. ---
  {
    const window = build();
    await settle(window);
    const shell = window.document.getElementById('sidebar-clickup-shell');

    thirdPartyBeforeSwap(window, shell);   // el objetivo de antes del lote
    shell.innerHTML = `<div id="sidebar-clickup-surface">${RAIL}</div>`;
    await settle(window);

    const body = window.document.body._x_dataStack[0];
    body.sidebarExpanded = false;
    await settle(window);
    body.sidebarExpanded = true;
    await settle(window);

    assert(
      !shell.classList.contains('is-expanded'),
      'DETECCION DE DANO: con el shell como objetivo del swap, su componente muere y el lateral no vuelve a abrirse.'
    );
  }

  console.log(`\nFailures: ${failures}`);
  process.exit(failures > 0 ? 1 : 0);
})();
