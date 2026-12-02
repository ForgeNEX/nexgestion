const fs = require('fs');
const os = require('os');
const path = require('path');
const { execFileSync } = require('child_process');

/**
 * LO QUE SE COMPONE EN EL DISENADOR ES BYTE A BYTE LO QUE ANTES SE TECLEABA.
 *
 * ---------------------------------------------------------------------------
 * POR QUE ESTA PRUEBA EXISTE, Y POR QUE ES DE NODE Y NO DE PHP
 * ---------------------------------------------------------------------------
 * La zona de campos dejo de pedir tres objetos JSON crudos -`options_json`,
 * `settings_json` y `validation_json`- y pasa a componerlos con controles: una
 * lista de opciones, cinco reglas de validacion y un `placeholder`. El
 * contrato del POST NO cambio, asi que la afirmacion que hay que sostener es
 * exacta: lo que esos controles escriben en los tres campos del formulario
 * tiene que ser lo MISMO que escribia una persona a mano.
 *
 * La mitad de servidor la cubre `custom_field_sections_validation_journey_test`
 * -guarda esas cadenas y comprueba que la ficha las pinta-. Pero quien las
 * COMPONE es el objeto de Alpine que vive en el atributo `x-data` de la vista,
 * y eso es JavaScript: leerlo y darlo por bueno es exactamente la clase de
 * prueba que esta serie no acepta. Aqui se rinde la vista de verdad con PHP,
 * se extrae el literal del atributo y se EJECUTAN sus metodos.
 *
 * No hace falta navegador: el objeto no toca el DOM en ninguno de los metodos
 * que se ejercitan -abrir el modal si, y por eso se sustituye-.
 *
 *     php tests/custom_field_designer_composition_test.js   NO: es node.
 *     node tests/custom_field_designer_composition_test.js
 */

const root = path.resolve(__dirname, '..');

let fallos = 0;
const comprueba = (obtenido, esperado, mensaje) => {
    const ok = JSON.stringify(obtenido) === JSON.stringify(esperado);
    if (!ok) fallos++;
    console.log((ok ? '[PASS] ' : '[FAIL] ') + mensaje + ' -> ' + JSON.stringify(obtenido)
        + (ok ? '' : ' (esperado ' + JSON.stringify(esperado) + ')'));
};

/* -------------------------------------------------------------------------
 * 1. Rendir la vista DE VERDAD.
 *
 * `db.php` tiene guarda de reentrada: con `$GLOBALS['pdo']` puesto y la
 * bandera, hace `return` sin abrir ninguna conexion. NO se toca la base de
 * datos real, igual que en los recorridos de PHP de esta misma zona.
 * ---------------------------------------------------------------------- */

const arnes = `<?php
declare(strict_types=1);
$baseDir = ${JSON.stringify(root)};
require_once $baseDir . '/src/CustomFields/CustomFieldService.php';
require_once $baseDir . '/src/CustomFields/CustomFieldSurfaceRegistry.php';
use App\\CustomFields\\CustomFieldService;

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE custom_field_definitions (id INTEGER PRIMARY KEY AUTOINCREMENT, owner_module_slug TEXT NOT NULL, entity_type TEXT NOT NULL, field_key TEXT NOT NULL, label TEXT NOT NULL, field_type TEXT NOT NULL, is_required INTEGER NOT NULL DEFAULT 0, options_json TEXT, settings_json TEXT, is_active INTEGER NOT NULL DEFAULT 1, sort_order INTEGER NOT NULL DEFAULT 100, section_key TEXT NOT NULL DEFAULT "general", validation_json TEXT, created_at TEXT, updated_at TEXT)');
$pdo->exec('CREATE TABLE custom_field_sections (id INTEGER PRIMARY KEY AUTOINCREMENT, entity_type TEXT NOT NULL, section_key TEXT NOT NULL, label TEXT NOT NULL, sort_order INTEGER NOT NULL DEFAULT 100, created_at TEXT, updated_at TEXT)');
$pdo->exec('CREATE TABLE custom_field_values (field_id INTEGER, entity_type TEXT, entity_id INTEGER, value_text TEXT, value_number REAL, value_date TEXT, value_datetime TEXT, value_json TEXT, PRIMARY KEY (field_id, entity_type, entity_id))');
$pdo->exec('CREATE TABLE clients (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, email TEXT, phone TEXT)');
$pdo->exec('CREATE TABLE prospects (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT)');
CustomFieldService::upsertDefinition($pdo, ['entity_type' => 'client', 'field_key' => 'canal', 'label' => 'Canal', 'field_type' => 'select', 'section_key' => 'contacto', 'options_json' => '["Email"]', 'is_active' => 1]);

$GLOBALS['pdo'] = $pdo;
$GLOBALS['nexgestion_db_bootstrapped'] = true;
require_once $baseDir . '/helpers.php';

$gestor_modulos = new class {
    public function tienePermiso(string $m, string $p, ?int $g = null): bool { return true; }
    public function obtenerSuperficiesCamposPersonalizados(?int $g = null): array { return []; }
};
$current_group_id = 1;
$_GET = ['view' => 'configuracion_campos', 'entity_type' => 'client'];
$_POST = [];
include $baseDir . '/views/configuracion_campos.php';
`;

const arnesRuta = path.join(fs.mkdtempSync(path.join(os.tmpdir(), 'cfd-')), 'render.php');
fs.writeFileSync(arnesRuta, arnes);
const html = execFileSync('php', [arnesRuta], { encoding: 'utf8', maxBuffer: 32 * 1024 * 1024 });

/* -------------------------------------------------------------------------
 * 2. Extraer el literal del atributo `x-data` y darle vida.
 *
 * El atributo lleva comillas simples, asi que el navegador decodifica
 * `&quot;` a `"` antes de que Alpine evalue. Se hace lo mismo aqui: si el
 * literal no fuera JavaScript valido, esto reventaria, que es justo lo que
 * una prueba de cadenas no descubriria.
 * ---------------------------------------------------------------------- */

const bruto = /x-data='([\s\S]*?)'\n\s*>/.exec(html);
if (!bruto) {
    console.log('[FAIL] La vista declara su componente de Alpine en un atributo `x-data`.');
    process.exit(1);
}
const literal = bruto[1]
    .replace(/&quot;/g, '"')
    .replace(/&#039;/g, "'")
    .replace(/&lt;/g, '<')
    .replace(/&gt;/g, '>')
    .replace(/&amp;/g, '&');

let disenador;
try {
    // eslint-disable-next-line no-eval
    disenador = eval('(' + literal + ')');
} catch (error) {
    console.log('[FAIL] El literal de `x-data` es JavaScript valido. -> ' + error.message);
    process.exit(1);
}
console.log('[PASS] El literal de `x-data` es JavaScript valido y se puede evaluar.');

// Lo unico que toca el DOM es abrir el modal: se sustituye por un doble.
disenador.abre = () => {};
disenador.$nextTick = (fn) => fn();
disenador.$refs = {};

/* -------------------------------------------------------------------------
 * 3. LAS DOS FUENTES VIENEN DEL SERVIDOR, NO DE UNA COPIA EN EL CLIENTE.
 *
 * `reglasPorTipo` se construye llamando a
 * `CustomFieldService::validationRulesForType()` tipo a tipo, y
 * `tiposConOpciones` es `CustomFieldService::optionTypes()`. Si alguien
 * volviera a escribir una de las dos listas a mano en la vista, estas dos
 * afirmaciones seguirian pasando -son las mismas cifras- pero la de PHP
 * (`custom_field_sections_validation_journey_test`) dejaria de coincidir en
 * cuanto el servicio cambiara. Aqui se comprueba que lo que baja al navegador
 * es lo que el servidor aplica HOY.
 * ---------------------------------------------------------------------- */

comprueba(disenador.tiposConOpciones, ['select', 'multiselect'], 'Los tipos con opciones bajan del servicio.');
comprueba(disenador.reglasPorTipo.text, ['min_length', 'max_length', 'pattern'], 'Las reglas de la familia texto bajan del servicio.');
comprueba(disenador.reglasPorTipo.integer, ['min', 'max'], 'Y las de la familia numerica.');
comprueba(disenador.reglasPorTipo.bool, [], 'Un tipo sin reglas baja con la lista vacia, no ausente.');

/* -------------------------------------------------------------------------
 * 4. EL ALTA: la clave se deriva de la etiqueta.
 * ---------------------------------------------------------------------- */

disenador.abrirAlta();
disenador.campo.label = 'Preferencia de contacto';
disenador.derivaClave();
comprueba(disenador.campo.field_key, 'preferencia_de_contacto', 'La clave tecnica se deriva de la etiqueta.');

disenador.campo.label = 'Nº de póliza (2026)';
disenador.derivaClave();
comprueba(disenador.campo.field_key, 'n_de_poliza_2026', 'Acentos, simbolos y espacios caen a la forma que el servidor exige.');
comprueba(/^[a-z0-9_]+$/.test(disenador.campo.field_key), true, 'Y la derivada cumple `[a-z0-9_]+`, que es lo que valida `upsertDefinition()`.');

disenador.claveTocada = true;
disenador.campo.label = 'Otro nombre';
disenador.derivaClave();
comprueba(disenador.campo.field_key, 'n_de_poliza_2026', 'En cuanto alguien toca la clave, deja de derivarse.');

/* -------------------------------------------------------------------------
 * 5. LAS OPCIONES: una lista que compone el MISMO `options_json`.
 * ---------------------------------------------------------------------- */

disenador.abrirAlta();
disenador.campo.field_type = 'select';
disenador.cambiaTipo();
comprueba(disenador.usaOpciones(), true, 'El editor de opciones se ensena en `select`.');
disenador.nuevaOpcion = 'Email';
disenador.anadeOpcion();
disenador.nuevaOpcion = 'Teléfono';
disenador.anadeOpcion();
disenador.nuevaOpcion = 'Email';
disenador.anadeOpcion();
comprueba(disenador.campo.options_json, '["Email","Teléfono"]', 'LO COMPUESTO ES LO QUE SE TECLEABA: mismo `options_json`, sin repetidos.');
disenador.quitaOpcion(0);
comprueba(disenador.campo.options_json, '["Teléfono"]', 'Quitar una opcion recompone el campo del POST.');
disenador.campo.field_type = 'text';
disenador.cambiaTipo();
comprueba(disenador.campo.options_json, '', 'Un tipo que no admite opciones no arrastra la lista al POST.');
comprueba(disenador.usaOpciones(), false, 'Y el editor deja de ensenarse.');

/* -------------------------------------------------------------------------
 * 6. LA VALIDACION: controles que componen el MISMO `validation_json`, y solo
 *    los que el tipo admite. El servidor sigue rechazando lo demas: esto
 *    ayuda, no releva.
 * ---------------------------------------------------------------------- */

comprueba(disenador.reglasAdmitidas(), ['min_length', 'max_length', 'pattern'], '`text` ofrece las tres reglas de texto.');
disenador.reglas.max_length = '40';
disenador.vuelcaReglas();
comprueba(disenador.campo.validation_json, '{"max_length":40}', 'LO COMPUESTO ES LO QUE SE TECLEABA: `{"max_length":40}`.');
disenador.reglas.min_length = '3';
disenador.vuelcaReglas();
comprueba(disenador.campo.validation_json, '{"min_length":3,"max_length":40}', 'Dos cotas, con el numero como numero y no como cadena.');
disenador.reglas.pattern = '[A-Z]{2}[0-9]+';
disenador.vuelcaReglas();
comprueba(
    disenador.campo.validation_json,
    '{"min_length":3,"max_length":40,"pattern":"[A-Z]{2}[0-9]+"}',
    'El patron viaja SIN delimitadores, que es como lo guarda el servicio.'
);
disenador.campo.field_type = 'integer';
disenador.cambiaTipo();
comprueba(disenador.campo.validation_json, '', 'Al cambiar de familia se retiran las reglas que el tipo nuevo no admite.');
disenador.reglas.min = '0';
disenador.reglas.max = '50';
disenador.vuelcaReglas();
comprueba(disenador.campo.validation_json, '{"min":0,"max":50}', 'Las cotas numericas componen su propio objeto.');
disenador.campo.field_type = 'bool';
disenador.cambiaTipo();
comprueba(disenador.campo.validation_json, '', 'Un tipo sin reglas manda vacio, que es «sin reglas» para el servicio.');

/* -------------------------------------------------------------------------
 * 7. LOS AJUSTES: el `placeholder` NO puede pisar lo demas.
 *
 * `settings_json` guarda tambien `transfer_on_conversion`, que es lo que
 * decide si un valor viaja al convertir un prospecto en cliente. Un control
 * que reescribiera el objeto entero borraria esa clave sin decirlo.
 * ---------------------------------------------------------------------- */

disenador.campo.settings_json = '{"transfer_on_conversion":true}';
disenador.ajustesDesdeCrudo();
comprueba(disenador.ajustePlaceholder, '', 'Un ajuste ajeno no se lee como `placeholder`.');
disenador.ajustePlaceholder = 'Escribe aquí';
disenador.vuelcaAjustes();
comprueba(
    disenador.campo.settings_json,
    '{"transfer_on_conversion":true,"placeholder":"Escribe aquí"}',
    'El `placeholder` se anade SIN borrar el resto de ajustes.'
);
disenador.ajustePlaceholder = '';
disenador.vuelcaAjustes();
comprueba(disenador.campo.settings_json, '{"transfer_on_conversion":true}', 'Y vaciarlo lo retira conservando lo demas.');

/*
 * LA VIA DE ESCAPE SIGUE SIENDO DEL USUARIO. Si el JSON crudo no parsea, los
 * controles NO lo pisan: se queda tal cual para que el servidor diga que pasa.
 */
disenador.campo.settings_json = '{roto';
disenador.ajustePlaceholder = 'x';
disenador.vuelcaAjustes();
comprueba(disenador.campo.settings_json, '{roto', 'Un JSON que no parsea no se pisa: sigue siendo lo que el usuario escribio.');

/* -------------------------------------------------------------------------
 * 8. LA EDICION: lo almacenado se lee en los controles, y la clave no se
 *    rederiva.
 * ---------------------------------------------------------------------- */

disenador.abrirEdicion({
    id: 7,
    owner_module_slug: 'crm_core',
    field_key: 'canal',
    label: 'Canal',
    field_type: 'select',
    section_key: 'contacto',
    options_json: '["Email","Teléfono"]',
    settings_json: '{"placeholder":"Elige"}',
    validation_json: '',
    is_required: true,
    is_active: true,
    sort_order: 10
});
comprueba(disenador.modo, 'editar', 'Editar entra por la misma superficie que el alta.');
comprueba(disenador.opciones, ['Email', 'Teléfono'], 'La lista de opciones sale del JSON almacenado.');
comprueba(disenador.ajustePlaceholder, 'Elige', 'Y el `placeholder` tambien.');
comprueba(disenador.seccionElegida, 'contacto', 'La seccion almacenada queda elegida en el desplegable.');
disenador.campo.label = 'Canal preferido';
disenador.derivaClave();
comprueba(disenador.campo.field_key, 'canal', 'AL EDITAR LA CLAVE NO SE REDERIVA: es la direccion del dato, no un derivado del nombre.');

/* -------------------------------------------------------------------------
 * 9. LA SECCION: se elige, o se nombra una nueva.
 * ---------------------------------------------------------------------- */

comprueba(
    disenador.seccionesConocidas.map((fila) => fila.key).includes('contacto'),
    true,
    'El desplegable ofrece las secciones que ya existen.'
);
disenador.seccionElegida = '__nueva__';
disenador.cambiaSeccion();
comprueba(disenador.campo.section_key, '', 'Elegir «crear una nueva» vacia la clave para que se escriba.');
comprueba(disenador.saneaClave('Documentos Legales'), 'documentos_legales', 'Lo tecleado se sanea a la forma que el servidor exige.');
disenador.seccionElegida = 'general';
disenador.cambiaSeccion();
comprueba(disenador.campo.section_key, 'general', 'Y elegir una existente la fija en el POST.');

console.log('');
if (fallos > 0) {
    console.log(`custom_field_designer_composition_test: ${fallos} fallo(s).`);
    process.exit(1);
}
console.log('custom_field_designer_composition_test: OK — lo que componen los controles es lo que antes se tecleaba.');
