const fs = require('fs');
const path = require('path');
const { JSDOM } = require('jsdom');

const alpineSource = fs.readFileSync(
  path.join(__dirname, '..', 'assets', 'vendor', 'alpine', 'alpine.min.js'),
  'utf8'
);

const dom = new JSDOM(`<!doctype html>
<html><body x-data="{
  sidebarExpanded: false,
  toggleCount: 0,
  toggleSidebarExpanded() {
    this.toggleCount += 1;
    this.sidebarExpanded = !this.sidebarExpanded;
  }
}">
  <div id="sidebar-clickup-shell"></div>
</body></html>`, {
  runScripts: 'outside-only',
  pretendToBeVisual: true,
  url: 'http://localhost/admin.php'
});

const { window } = dom;
window.eval(alpineSource);

const settle = async () => {
  await Promise.resolve();
  await new Promise((resolve) => window.setTimeout(resolve, 0));
};

(async () => {
  await settle();
  const shell = window.document.getElementById('sidebar-clickup-shell');
  const state = window.document.body._x_dataStack[0];

  for (let swap = 1; swap <= 3; swap += 1) {
    shell.innerHTML = '<button type="button" class="clickup-sidebar-toggle" @click="toggleSidebarExpanded()">Toggle</button>';
    await settle();

    shell.querySelector('button').dispatchEvent(new window.MouseEvent('click', { bubbles: true }));
    await settle();

    if (state.toggleCount !== swap) {
      throw new Error(`El swap ${swap} registró ${state.toggleCount} toggles; se esperaba ${swap}.`);
    }
  }

  console.log('sidebar_clickup_alpine_lifecycle_test: OK');
})().catch((error) => {
  console.error(error);
  process.exit(1);
});
