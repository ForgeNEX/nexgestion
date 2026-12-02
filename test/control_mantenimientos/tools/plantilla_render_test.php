<?php

declare(strict_types=1);

/**
 * Prueba de render del esqueleto.
 *
 * ---------------------------------------------------------------------------
 * POR QUE UNA PRUEBA DE RENDER Y NO SOLO EL TRINQUETE
 * ---------------------------------------------------------------------------
 * `plantilla_contract_test.php` lee el fuente: comprueba que las llamadas a las
 * primitivas ESTAN. Eso no dice que la pantalla salga. Una vista puede tener
 * todas las llamadas correctas y morir por un contrato de CoreList mal
 * declarado -`ListDefinition` LANZA si falta busqueda, orden, paginacion o
 * navegacion- o dejar el modal cerrado tras un error.
 *
 * Por eso esta prueba monta el RECORRIDO ENTERO: listado, alta, edicion,
 * busqueda, filtros, estado fuera de contrato y feedback. Aislar una funcion y
 * darla por buena es como se deja la pantalla rota con la prueba en verde.
 *
 * ---------------------------------------------------------------------------
 * NO TOCA LA BASE DE DATOS REAL
 * ---------------------------------------------------------------------------
 * Levanta un SQLite EN MEMORIA y le aplica `db/install.sqlite.sql`, que de paso
 * verifica que el esquema del modulo es aplicable. No lee `config.php`, no abre
 * la conexion del CRM y no instancia `GestorModulos` -que reconcilia el
 * registro y escribe en disco-.
 *
 * Ejecutar:  php modules/control_mantenimientos/tools/plantilla_render_test.php
 */

$moduloDir = dirname(__DIR__);
$raizDir = dirname($moduloDir, 2);

require_once $raizDir . '/vendor/autoload.php';
require_once $raizDir . '/helpers.php';

$fallos = 0;
$afirmar = static function (bool $condicion, string $mensaje) use (&$fallos): void {
    echo ($condicion ? '[PASS] ' : '[FAIL] ') . $mensaje . PHP_EOL;
    if (!$condicion) {
        $fallos++;
    }
};

/* -------------------------------------------------------------------------
 * Esquema en memoria. El troceo por `;` es el mismo criterio que usa el
 * instalador del core, asi que un fichero que no se pueda trocear aqui tampoco
 * se instalaria alli.
 * ---------------------------------------------------------------------- */
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$sql = (string) file_get_contents($moduloDir . '/db/install.sqlite.sql');
foreach (preg_split('/;\s*\R/', $sql) ?: [] as $sentencia) {
    $sentencia = trim((string) preg_replace('/^\s*--.*$/m', '', $sentencia));
    if ($sentencia !== '') {
        $pdo->exec($sentencia);
    }
}
$afirmar(true, 'El esquema SQLite del modulo se aplica sin error.');

$pdo->exec(
    "INSERT INTO plt_servicios (codigo, nombre, categoria, precio_cents, duracion_min, activo, notas) VALUES
     ('REV-100', 'Revision general', 'mantenimiento', 4500, 60, 1, 'nota interna'),
     ('DIA-200', 'Diagnostico electronico', 'diagnostico', 9000, 45, 1, NULL),
     ('URG-300', 'Asistencia urgente', 'urgente', 15000, 30, 0, NULL)"
);

/**
 * Renderiza una vista del modulo tal y como la incluye `router.php`: con
 * `$pdo` y `$module_action_result` en el ambito, y `$_GET` ya poblado.
 */
$render = static function (string $vista, array $get, array $resultado) use ($moduloDir, $pdo): string {
    $_GET = $get;
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $module_action_result = $resultado;
    ob_start();
    include $moduloDir . '/views/' . $vista;

    return (string) ob_get_clean();
};

/* -------------------------------------------------------------------------
 * 1) LISTADO.
 * ---------------------------------------------------------------------- */
$html = $render('servicios.php', [], []);
$afirmar(str_contains($html, 'data-ds-component="module-hero"'), 'servicios.php compone CoreHero.');
$afirmar(str_contains($html, 'ui-selectable-track'), 'La barra de seccion pinta su pista.');
$afirmar(
    substr_count($html, 'ui-selectable ui-selectable--segment') === 2,
    'Las dos pestanas consumen la primitiva de seleccionado.'
);
$afirmar(
    substr_count($html, 'aria-current="page"') === 1 && str_contains($html, 'aria-current="false"'),
    'Exactamente una pestana esta activa, y el estado viaja como atributo.'
);
$afirmar(str_contains($html, 'plantilla-servicios'), 'CoreList monta su superficie con el id declarado.');
$afirmar(
    str_contains($html, 'Revision general') && str_contains($html, 'Diagnostico electronico'),
    'Las filas del listado llegan al HTML.'
);
$afirmar(str_contains($html, '45,00 EUR'), 'El precio se formatea en el dominio, no en la columna.');
$afirmar(str_contains($html, 'ui-btn'), 'La accion primaria del hero consume la primitiva de boton.');
$afirmar(
    preg_match('#<span class="[^"]*inline-flex[^"]*">Mantenimiento</span>#', $html) === 1,
    'La categoria sale como insignia de la primitiva.'
);
$afirmar(str_contains($html, 'ui-field'), 'Los controles de filtro consumen la primitiva de campo.');
$afirmar(!str_contains($html, 'core-pines-modal__dialog'), 'Sin `open_create`, el modal no se renderiza.');

/* -------------------------------------------------------------------------
 * 2) ALTA.
 * ---------------------------------------------------------------------- */
$html = $render('servicios.php', ['open_create' => '1'], []);
$afirmar(str_contains($html, 'core-pines-modal__dialog'), 'Con `open_create=1` se abre el formulario.');
$afirmar(substr_count($html, 'ui-field') >= 7, 'Los controles del formulario pasan por la primitiva.');
$afirmar(str_contains($html, 'class="ui-field-label'), 'Las etiquetas salen de `ui_field_label_classes()`.');
$afirmar(str_contains($html, 'ui-field-help'), 'Las notas salen de `ui_field_help_classes()`.');
$afirmar(str_contains($html, 'ui-field--choice'), 'La casilla usa la variante `choice`, que no es una caja de texto.');
$afirmar(str_contains($html, 'action=create_servicio'), 'El formulario apunta a la accion de alta.');

/* -------------------------------------------------------------------------
 * 3) EDICION.
 * ---------------------------------------------------------------------- */
$html = $render('servicios.php', ['open_edit' => '2'], []);
$afirmar(str_contains($html, 'action=update_servicio'), 'El formulario apunta a la accion de edicion.');
$afirmar(str_contains($html, 'value="DIA-200"'), 'La edicion precarga el registro.');
$afirmar(str_contains($html, 'value="90.00"'), 'El precio guardado en centimos vuelve a euros en el formulario.');

/* -------------------------------------------------------------------------
 * 4) BUSQUEDA, FILTRO Y ORDEN.
 * ---------------------------------------------------------------------- */
$html = $render('servicios.php', ['q' => 'urg', 'actividad' => '0', 'sort' => 'precio_desc', 'per_page' => '25'], []);
$afirmar(
    str_contains($html, 'Asistencia urgente') && !str_contains($html, 'Revision general'),
    'La busqueda y el filtro de actividad recortan el resultado.'
);

/* -------------------------------------------------------------------------
 * 5) ESTADO FUERA DE CONTRATO.
 *
 * CoreList v2 valida el estado y LANZA si no encaja. Sin el saneado de la
 * vista, un `?sort=` inventado no da un listado raro: tumba la pantalla.
 * ---------------------------------------------------------------------- */
$html = $render('servicios.php', ['sort' => 'x;DROP', 'per_page' => '999', 'categoria' => 'inventada', 'page' => '0'], []);
$afirmar(
    str_contains($html, 'data-ds-component="module-hero"'),
    'Un estado fuera de contrato se normaliza y la vista sigue renderizando.'
);

/* -------------------------------------------------------------------------
 * 6) FEEDBACK.
 * ---------------------------------------------------------------------- */
$html = $render('servicios.php', [], ['ok' => true, 'message' => 'Servicio creado correctamente.']);
$afirmar(
    str_contains($html, 'data-action-feedback="1"') && str_contains($html, 'data-feedback-type="success"'),
    'El exito emite el portador del toast global, sin recuadro propio.'
);
$html = $render('servicios.php', ['open_create' => '1'], ['ok' => false, 'error' => 'Codigo repetido.']);
$afirmar(str_contains($html, 'data-feedback-type="error"'), 'El error emite el portador con tipo error.');
$afirmar(str_contains($html, 'core-pines-modal__dialog'), 'Tras un error, el formulario sigue abierto para corregir.');

/* -------------------------------------------------------------------------
 * 7) AJUSTES: la via declarativa.
 * ---------------------------------------------------------------------- */
$html = $render('ajustes.php', [], []);
$afirmar(
    str_contains($html, 'core-form-grid') && str_contains($html, 'data-core-form-field="1"'),
    'ajustes.php compone campos declarativos de CoreForm.'
);
$afirmar(
    str_contains($html, 'core-form-control ui-field'),
    'El partial declarativo delega la piel en la primitiva: misma clase que la via manual.'
);
$afirmar(
    str_contains($html, 'core-action') && str_contains($html, 'ui-btn'),
    'CoreAction delega la piel en la primitiva de boton.'
);
$afirmar(str_contains($html, 'ui-selectable-track'), 'ajustes.php comparte la misma barra de seccion.');

/* -------------------------------------------------------------------------
 * 8) VALIDACION COMPARTIDA entre alta y edicion.
 * ---------------------------------------------------------------------- */
require_once $moduloDir . '/lib.php';
$afirmar(plt_validar_servicio(['codigo' => 'AB', 'nombre' => 'Servicio'])['ok'] === true, 'La validacion acepta un registro minimo correcto.');
$afirmar(plt_validar_servicio(['codigo' => 'a b!', 'nombre' => 'Servicio'])['ok'] === false, 'La validacion rechaza un codigo con caracteres no admitidos.');
$afirmar(plt_validar_servicio(['codigo' => 'AB', 'nombre' => 'Servicio', 'categoria' => 'inventada'])['ok'] === false, 'La validacion rechaza una categoria fuera del catalogo.');
$afirmar(plt_validar_servicio(['codigo' => 'AB', 'nombre' => 'Servicio', 'precio' => '12,50'])['data']['precio_cents'] === 1250, 'El precio con coma decimal se guarda en centimos.');

echo PHP_EOL . ($fallos === 0 ? 'OK: el esqueleto renderiza el recorrido completo.' : "FALLOS: {$fallos}") . PHP_EOL;
exit($fallos === 0 ? 0 : 1);
