'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { JSDOM } = require('jsdom');

const source = fs.readFileSync(path.join(__dirname, '../views/form.php'), 'utf8');
const script = source.match(/<script data-fragment-script="cv-form">([\s\S]*?)<\/script>/)?.[1];
assert.ok(script, 'El formulario publica el fragmento JavaScript esperado.');

const ui = {
  buttonPrimarySm: 'core-button-primary-sm',
  buttonSecondarySm: 'core-button-secondary-sm',
  buttonDangerSm: 'core-button-danger-sm',
  buttonGhostSm: 'core-button-ghost-sm',
  buttonPrimaryMd: 'core-button-primary-md',
  buttonSecondaryMd: 'core-button-secondary-md',
  buttonDangerMd: 'core-button-danger-md',
  fieldChoice: 'core-choice',
};
const cfg = {
  id: 23,
  esNuevo: false,
  esAdmin: true,
  urls: { dupCheck: 'router.php?view=capt_form&action=dup_check' },
  ui,
};
const markup = `
  <div data-module-root="captacion_vehiculos" id="cv-form-root">
    <form class="cv-form">
      <input type="tel" name="prop_tel1" value="600000000">
      <input type="hidden" name="dup_token" id="cv-dup-token">
      <input type="hidden" name="dup_forzar_token" id="cv-dup-forzar-token">
      <button id="cv-guardar" type="submit"></button>
      <p id="cv-guardar-aviso" hidden><span id="cv-guardar-aviso-txt"></span></p>
    </form>
    <div id="cv-dup-panel"></div>
  </div>`;
const dom = new JSDOM(markup, { runScripts: 'outside-only', url: 'https://crm.example.test/' });
const { window } = dom;
window.document.getElementById('cv-form-root').setAttribute('data-cv-cfg', JSON.stringify(cfg));
const response = {
  ok: true,
  candidatos: [{
    id: 91,
    nivel: 'bloqueo',
    campo: 'prop_tel1',
    pct: 100,
    motivo: 'teléfono exacto',
    comercial: 'Agente existente',
    asignado_en: '2026-09-20',
    matricula: '1234ABC',
    marca: 'Marca',
    modelo: 'Modelo',
    anio: '2021',
    plataforma_label: 'Web',
    estado_label: 'Nuevo',
    alta: '2026-09-01',
    ultimo_contacto: '2026-09-20',
    ultimo_contacto_resultado: 'Pendiente',
    ficha_url: 'router.php?view=capt_ficha&id=91',
  }, {
    id: 92, nivel: 'aviso', campo: 'prop_tel1', pct: 75, motivo: 'nombre similar',
    comercial: 'Agente aviso', ficha_url: 'router.php?view=capt_ficha&id=92',
  }, {
    id: 93, nivel: 'archivo', campo: 'prop_tel1', pct: 65, motivo: 'coincidencia archivada',
    comercial: 'Agente archivo', ficha_url: 'router.php?view=capt_ficha&id=93',
  }, {
    id: 94, nivel: 'libre', campo: 'prop_tel1', pct: 60, motivo: 'coincidencia liberada',
    comercial: 'Agente libre', ficha_url: 'router.php?view=capt_ficha&id=94',
  }],
};
window.cvPost = (_url, _payload, callback) => {
  if (callback) callback(response);
  return Promise.resolve();
};
window.cvConfirm = () => {};
window.eval(script);
window.document.dispatchEvent(new window.Event('DOMContentLoaded', { bubbles: true }));

setTimeout(() => {
  const panel = window.document.getElementById('cv-dup-panel');
  const viewButton = panel.querySelector('[data-cv-nav]');
  const handoverButton = panel.querySelector('[data-cv-traspaso]');
  const forceButton = panel.querySelector('[data-cv-forzar]');
  const saveButton = window.document.getElementById('cv-guardar');
  assert.ok(viewButton && viewButton.classList.contains(ui.buttonDangerSm), 'El mount dinámico aplica el tono CoreButton al enlace de ficha.');
  assert.ok(handoverButton && handoverButton.classList.contains(ui.buttonDangerSm), 'El mount dinámico conserva la acción de traspaso con CoreButton.');
  assert.ok(forceButton && forceButton.classList.contains(ui.buttonSecondarySm), 'El mount dinámico conserva la acción administrativa con CoreButton.');
  assert.ok(panel.querySelector('[data-ds-tone="danger"]'), 'El bloqueo conserva tono semántico danger.');
  assert.ok(panel.querySelector('[data-ds-tone="warning"]'), 'El posible duplicado conserva tono semántico warning.');
  assert.ok(panel.querySelector('[data-ds-tone="info"]'), 'El archivo conserva tono semántico info.');
  assert.ok(panel.querySelector('[data-ds-tone="neutral"]'), 'La captación liberada conserva tono neutral.');
  assert.equal(saveButton.disabled, true, 'El bloqueo sigue impidiendo guardar.');
  assert.equal(panel.textContent.includes('Agente existente'), true, 'El panel conserva los datos del candidato.');

  const preflightDom = new JSDOM(`
    <div id="cv-form-root">
      <div id="cv-preflight"><input id="cv-pf-tel" value="600000000"><button id="cv-pf-comprobar"></button></div>
      <p id="cv-pf-error" hidden><span id="cv-pf-error-txt"></span></p>
      <div id="cv-pf-resultado"></div>
      <div id="cv-form-cuerpo" hidden><form class="cv-form">
        <input type="hidden" id="cv-dup-token"><input type="hidden" id="cv-dup-forzar-token">
      </form></div>
    </div>`, { runScripts: 'outside-only', url: 'https://crm.example.test/' });
  const preflightWindow = preflightDom.window;
  preflightWindow.document.getElementById('cv-form-root').setAttribute('data-cv-cfg', JSON.stringify({
    ...cfg,
    id: 0,
    esNuevo: true,
    urls: { dupCheck: 'router.php?view=capt_form&action=dup_check', dupForzar: 'router.php?view=capt_form&action=dup_forzar' },
  }));
  preflightWindow.cvPost = (_url, _payload, callback) => {
    if (callback) callback(response);
    return Promise.resolve();
  };
  preflightWindow.cvConfirm = () => {};
  preflightWindow.eval(script);
  preflightWindow.document.dispatchEvent(new preflightWindow.Event('DOMContentLoaded', { bubbles: true }));
  preflightWindow.document.getElementById('cv-pf-comprobar').click();
  const preflightResult = preflightWindow.document.getElementById('cv-pf-resultado');
  assert.ok(preflightResult.querySelector('[data-cv-nav]').classList.contains(ui.buttonDangerSm), 'El paso previo aplica CoreButton a la tarjeta de duplicado.');
  assert.ok(preflightResult.querySelector('[data-cv-pf-forzar]').classList.contains(ui.buttonSecondarySm), 'El paso previo mantiene la acción de forzado con CoreButton.');
  assert.ok(preflightResult.querySelector('[data-ds-tone="danger"]'), 'El paso previo conserva danger para el bloqueo.');
  assert.ok(preflightResult.querySelector('[data-ds-tone="warning"]'), 'El paso previo conserva warning para un aviso.');
  assert.ok(preflightResult.querySelector('[data-ds-tone="info"]'), 'El paso previo conserva info para un archivo.');
  assert.ok(preflightResult.querySelector('[data-ds-tone="neutral"]'), 'El paso previo conserva neutral para una captación liberada.');
  preflightDom.window.close();

  dom.window.close();
  process.stdout.write('captacion_form_runtime_test: OK\n');
}, 220);
