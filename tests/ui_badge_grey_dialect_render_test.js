/**
 * RENDER del DIALECTO GRIS: el contenedor entero, no la funcion aislada.
 *
 * ---------------------------------------------------------------------------
 * POR QUE ESTA PRUEBA Y NO UN CONTRATO DE CADENAS
 * ---------------------------------------------------------------------------
 * `tests/ui_badge_primitive_contract_test.php` comprueba lo que la primitiva
 * DEVUELVE y `tests/ui_badge_handwritten_guard_test.php` comprueba lo que el
 * arbol ESCRIBE. Las dos pueden estar verdes con la pantalla rota, porque
 * ninguna renderiza nada: en este repositorio eso ya paso cuatro lotes
 * seguidos.
 *
 * Esta prueba coge CONTENEDORES REALES de vistas reales, los renderiza con PHP
 * de verdad y afirma sobre TODOS los hijos del contenedor, no sobre el hijo que
 * a uno le interesa. El marcado NO se retipea: se extrae del fichero por rango
 * de lineas, asi que si alguien reescribe esas lineas la prueba mide el codigo
 * nuevo, no una copia fosilizada.
 *
 * Cubre ademas los huecos que la Forma D del detector declara no poder ver:
 * la conmutacion en runtime (una insignia que cambia de tono segun una bandera)
 * se ejercita AQUI, renderizando el mismo contenedor con la bandera puesta y
 * quitada y comprobando que las dos pieles salen de la primitiva y son
 * distintas entre si.
 */

import { JSDOM } from 'jsdom';
import fs from 'node:fs';
import path from 'node:path';
import os from 'node:os';
import { execFileSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');

let failures = 0;
const assert = (condition, message) => {
    console.log(`${condition ? '[PASS]' : '[FAIL]'} ${message}`);
    if (!condition) {
        failures += 1;
    }
};

/** Extrae un rango de lineas [desde, hasta] (1-indexado) del fichero REAL. */
const sourceRange = (relative, from, to) => {
    const lines = fs.readFileSync(path.join(root, relative), 'utf8').split('\n');
    return lines.slice(from - 1, to).join('\n');
};

/** Renderiza un fragmento con PHP real, con las variables que necesite. */
const render = (fragment, preludePhp) => {
    const file = path.join(os.tmpdir(), `ui_badge_grey_${process.pid}_${Math.random().toString(36).slice(2)}.php`);
    const helpers = path.join(root, 'helpers.php').replace(/\\/g, '/');
    fs.writeFileSync(
        file,
        `<?php require '${helpers}'; ${preludePhp} ?>\n<div id="probe">\n${fragment}\n</div>\n`,
        'utf8',
    );
    try {
        return execFileSync('php', [file], { encoding: 'utf8' });
    } finally {
        fs.unlinkSync(file);
    }
};

/* Tokens que la migracion tenia que RETIRAR del marcado. */
const RAW_HUE = /\b(?:bg|text|border)-(?:slate|gray|grey|zinc|neutral|stone|red|orange|amber|yellow|lime|green|emerald|teal|cyan|sky|blue|indigo|violet|purple|fuchsia|pink|rose)-\d{2,3}(?:\/\d{1,3})?\b/;
const RAW_THEME_COLOR = /\b(?:bg|text|border)-(?:primary|secondary|tertiary|neutral|surface|white|canvas|card|sunken|muted)(?:\/\d{1,3})?\b/;
/* La firma de la piel que sale de la primitiva. */
const PRIMITIVE_SKIN = /bg-\[var\(--ds-semantic-/;

/** Todos los <span> con geometria de pildora dentro del contenedor. */
const pillsIn = (document) => Array.from(document.querySelectorAll('#probe span')).filter((el) => {
    const c = el.getAttribute('class') || '';
    return /\brounded(?:-(?:xs|sm|md|lg|xl|2xl|3xl|full))?\b/.test(c) && /\bpx-[\d.]+\b/.test(c);
});

/**
 * Afirma sobre TODOS los hijos-pildora del contenedor: ninguno conserva color
 * crudo y todos llevan la piel de la primitiva.
 */
const assertContainerClean = (label, html, expectedPills) => {
    const { window } = new JSDOM(html);
    const pills = pillsIn(window.document);

    assert(
        pills.length === expectedPills,
        `${label}: el contenedor rinde sus ${expectedPills} pildoras (encontradas ${pills.length}).`,
    );

    const withRawHue = pills.filter((el) => RAW_HUE.test(el.getAttribute('class') || ''));
    assert(
        withRawHue.length === 0,
        `${label}: ninguna de las ${pills.length} pildoras conserva un matiz de Tailwind.`
            + (withRawHue.length === 0 ? '' : ` Restan: ${withRawHue.map((el) => el.getAttribute('class')).join(' | ')}`),
    );

    const withThemeToken = pills.filter((el) => RAW_THEME_COLOR.test(el.getAttribute('class') || ''));
    assert(
        withThemeToken.length === 0,
        `${label}: ninguna de las ${pills.length} pildoras pinta su color con un token de tema suelto.`
            + (withThemeToken.length === 0 ? '' : ` Restan: ${withThemeToken.map((el) => el.getAttribute('class')).join(' | ')}`),
    );

    const withoutSkin = pills.filter((el) => !PRIMITIVE_SKIN.test(el.getAttribute('class') || ''));
    assert(
        withoutSkin.length === 0,
        `${label}: las ${pills.length} pildoras reciben su piel de la primitiva.`
            + (withoutSkin.length === 0 ? '' : ` Sin piel: ${withoutSkin.map((el) => el.getAttribute('class')).join(' | ')}`),
    );

    return pills;
};

/* -------------------------------------------------------------------------
 * 1. `views/modulos.php`: la fila de insignias de slug de permiso.
 *
 * Es el contenedor que motivo el lote: tres pildoras identicas con la MISMA
 * cadena escrita a mano, repetida 25 veces en el fichero. Ademas es la prueba
 * de que la migracion NO paso el texto a mayusculas: su contenido es un
 * identificador de maquina (`configuracion_modulos.abrir_laboratorio`).
 * ---------------------------------------------------------------------- */

{
    const fragment = sourceRange('views/modulos.php', 809, 813);
    const html = render(fragment, '');
    const pills = assertContainerClean('modulos/permisos', html, 3);

    const texts = pills.map((el) => el.textContent.trim());
    assert(
        texts.every((t) => t === t.toLowerCase() && t.includes('configuracion_modulos.')),
        'modulos/permisos: el slug de permiso sigue en minusculas; la migracion no lo paso a mayusculas.',
    );

    const geometry = pills.map((el) => (el.getAttribute('class') || '')
        .split(/\s+/).filter((c) => /^(rounded|px-|py-|text-\[|label-mono|inline-flex|items-)/.test(c)).join(' '));
    assert(
        geometry.every((g) => g === geometry[0] && g.includes('rounded-xl') && g.includes('px-3') && g.includes('py-2')),
        `modulos/permisos: la caja no se ha movido (rounded-xl px-3 py-2). Encontrado: ${geometry[0]}`,
    );
}

/* -------------------------------------------------------------------------
 * 2. `views/configuracion_agentes.php`: la insignia que ninguna de las dos
 *    formas del detector veia, y que CONMUTA en runtime.
 * ---------------------------------------------------------------------- */

{
    const fragment = sourceRange('views/configuracion_agentes.php', 680, 682);

    const activeHtml = render(fragment, "$profile = ['is_active' => 1];");
    const inactiveHtml = render(fragment, "$profile = ['is_active' => 0];");

    const activePills = assertContainerClean('agentes/perfil activo', activeHtml, 1);
    const inactivePills = assertContainerClean('agentes/perfil inactivo', inactiveHtml, 1);

    const activeClass = activePills[0].getAttribute('class');
    const inactiveClass = inactivePills[0].getAttribute('class');

    assert(
        activeClass !== inactiveClass,
        'agentes: la insignia cambia de piel al conmutar is_active.',
    );
    assert(
        /--ds-semantic-status-success/.test(activeClass),
        'agentes: el perfil activo se pinta con el token de exito.',
    );
    assert(
        /--ds-semantic-surface-sunken/.test(inactiveClass) && !/status-success/.test(inactiveClass),
        'agentes: el perfil inactivo se pinta neutro, no de exito.',
    );
    assert(
        activePills[0].textContent.trim() === 'Activo' && inactivePills[0].textContent.trim() === 'Inactivo',
        'agentes: la etiqueta sigue diciendo Activo/Inactivo.',
    );
}

/* -------------------------------------------------------------------------
 * 3. `views/modulos.php`: la insignia de diagnostico de Labs, cuyo tono lo
 *    decide una bandera. Es uno de los casos que el detector de texto NO puede
 *    resolver -el color salia de un ternario dentro del `class`-, asi que la
 *    conmutacion se comprueba aqui, renderizando las dos ramas.
 * ---------------------------------------------------------------------- */

{
    const fragment = sourceRange('views/modulos.php', 719, 721);

    const okHtml = render(fragment, "$labs_diagnostics = ['configured' => true];");
    const koHtml = render(fragment, "$labs_diagnostics = ['configured' => false];");

    const okPills = assertContainerClean('modulos/labs configurado', okHtml, 1);
    const koPills = assertContainerClean('modulos/labs sin configurar', koHtml, 1);

    const okClass = okPills[0].getAttribute('class');
    const koClass = koPills[0].getAttribute('class');

    assert(okClass !== koClass, 'modulos/labs: la insignia cambia de piel con la bandera de diagnostico.');
    assert(
        /--ds-semantic-status-success/.test(okClass),
        'modulos/labs: con SSO listo se pinta con el token de exito.',
    );
    assert(
        /--ds-semantic-status-warning/.test(koClass),
        'modulos/labs: con variables ausentes se pinta con el token de aviso.',
    );
    assert(
        okPills[0].textContent.trim() === 'SSO listo' && koPills[0].textContent.trim() === 'Faltan variables',
        'modulos/labs: la etiqueta sigue diciendo SSO listo / Faltan variables.',
    );
}

console.log('');
console.log(failures === 0
    ? 'OK: los contenedores reales rinden su dialecto gris desde la primitiva.'
    : `FALLOS: ${failures}`);

process.exit(failures === 0 ? 0 : 1);
