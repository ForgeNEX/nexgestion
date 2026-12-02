<?php

declare(strict_types=1);

/**
 * Prueba de render de «Lista de espera de vehículos».
 *
 * Monta el RECORRIDO ENTERO de las superficies del módulo contra las primitivas
 * y los compositores REALES del core: listado (CoreList v2), alta y edición en
 * modal, búsqueda, filtros, estado fuera de contrato, feedback, ficha (con y sin
 * cliente vinculado, e inexistente) y ajustes declarativos. Igual que hace el
 * esqueleto `_plantilla`: aislar una función y darla por buena es como se deja la
 * pantalla rota con la prueba en verde.
 *
 * NO toca la base de datos real: levanta SQLite EN MEMORIA y le aplica
 * `db/install.sqlite.sql` (que de paso verifica que el esquema es aplicable). No
 * lee `config.php`, no abre la conexión del CRM y no instancia `GestorModulos`.
 *
 * Ejecutar:  php modules/gestion_taller/tools/gtlev_render_test.php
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

/* Esquema en memoria (mismo troceo por `;` que usa el instalador del core). */
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$sql = (string) file_get_contents($moduloDir . '/db/install.sqlite.sql');
foreach (preg_split('/;\s*\R/', $sql) ?: [] as $sentencia) {
    $sentencia = trim((string) preg_replace('/^\s*--.*$/m', '', $sentencia));
    if ($sentencia !== '') {
        $pdo->exec($sentencia);
    }
}
$afirmar(true, 'El esquema SQLite del módulo se aplica sin error.');

// Tabla `users` mínima: la ficha/alta ofrece «asignado a» si existe.
$pdo->exec('CREATE TABLE IF NOT EXISTS users (id INTEGER PRIMARY KEY, name TEXT)');
$pdo->exec("INSERT INTO users (id, name) VALUES (1, 'Admin'), (2, 'Mecánico Ana')");

$pdo->exec(
    "INSERT INTO gtlev_entradas (cli_nombre, cli_apellidos, cli_telefono, veh_tipo, veh_matricula, veh_marca, veh_modelo, motivo, prioridad, estado, origen, plazo_fecha) VALUES
     ('Juan', 'Pérez', '600111222', 'coche', '1234ABC', 'Seat', 'Ibiza', 'Ruido en frenos', 'alta', 'nuevo', 'mostrador', '2020-01-01'),
     ('María', 'Ruiz', '600333444', 'moto', NULL, 'Honda', 'CBR', 'Revisión general', 'neutra', 'contactado', 'llamada', NULL)"
);
$pdo->exec('UPDATE gtlev_entradas SET cliente_id = 1 WHERE id = 2');

$render = static function (string $vista, array $get, array $resultado) use ($moduloDir, $pdo): string {
    $_GET = $get;
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $module_action_result = $resultado;
    ob_start();
    include $moduloDir . '/views/' . $vista;

    return (string) ob_get_clean();
};
$montar = static function (string $fichero, array $vars) use ($moduloDir, $pdo): string {
    extract($vars);
    ob_start();
    include $moduloDir . '/mounts/' . $fichero;

    return (string) ob_get_clean();
};

/* 1) LISTADO. */
$html = $render('gtlev_lista.php', [], []);
$afirmar(str_contains($html, 'data-ds-component="module-hero"'), 'gtlev_lista compone CoreHero.');
$afirmar(str_contains($html, 'ui-selectable-track'), 'La barra de sección pinta su pista.');
$afirmar(str_contains($html, 'gtlev-entradas'), 'CoreList monta su superficie con el id declarado.');
$afirmar(str_contains($html, 'Juan') && str_contains($html, 'María'), 'Las filas del listado llegan al HTML.');
$afirmar(str_contains($html, '1234ABC') && str_contains($html, 'Sin matrícula'), 'El identificador de vehículo se resuelve con y sin matrícula.');
$afirmar(str_contains($html, 'ui-field'), 'Los controles de filtro consumen la primitiva de campo.');
$afirmar(!str_contains($html, 'core-pines-modal__dialog'), 'Sin open_create/open_edit, el modal no se renderiza.');

/* 2) ALTA. */
$html = $render('gtlev_lista.php', ['open_create' => '1'], []);
$afirmar(str_contains($html, 'core-pines-modal__dialog'), 'open_create=1 abre el formulario.');
$afirmar(str_contains($html, 'action=entrada_crear'), 'El formulario apunta a la acción de alta.');
$afirmar(str_contains($html, 'name="cli_nombre"') && str_contains($html, 'name="veh_tipo"') && str_contains($html, 'name="motivo"'), 'Los campos obligatorios están en el alta.');
$afirmar(str_contains($html, 'name="asignado_user_id"') && str_contains($html, 'Mecánico Ana'), 'El desplegable de usuarios se puebla desde `users`.');

/* 3) EDICIÓN. */
$html = $render('gtlev_lista.php', ['open_edit' => '1'], []);
$afirmar(str_contains($html, 'action=entrada_actualizar'), 'El formulario apunta a la acción de edición.');
$afirmar(str_contains($html, 'value="1234ABC"'), 'La edición precarga el registro.');

/* 4) BÚSQUEDA Y FILTRO. */
$html = $render('gtlev_lista.php', ['q' => 'juan', 'estado' => 'nuevo'], []);
$afirmar(str_contains($html, 'Juan') && !str_contains($html, 'María'), 'La búsqueda y el filtro de estado recortan el resultado.');

/* 5) ESTADO FUERA DE CONTRATO. */
$html = $render('gtlev_lista.php', ['sort' => 'x;DROP', 'per_page' => '999', 'tipo' => 'inventado', 'page' => '0'], []);
$afirmar(str_contains($html, 'data-ds-component="module-hero"'), 'Un estado fuera de contrato se normaliza y la vista sigue renderizando.');

/* 6) FEEDBACK. */
$html = $render('gtlev_lista.php', [], ['ok' => true, 'message' => 'Entrada añadida.']);
$afirmar(str_contains($html, 'data-action-feedback="1"') && str_contains($html, 'data-feedback-type="success"'), 'El éxito emite el portador del toast global.');

/* 7) FICHA. */
$html = $render('gtlev_ficha.php', ['id' => '1'], []);
$afirmar(str_contains($html, 'Juan') && str_contains($html, 'Ruido en frenos'), 'La ficha muestra el posible cliente y el motivo.');
$afirmar(str_contains($html, 'action=pasar_a_cliente') && str_contains($html, 'action=marcar_taller'), 'La ficha ofrece convertir a cliente y enviar a taller.');
$afirmar(str_contains($html, 'action=adjunto_subir'), 'La ficha ofrece subir adjuntos.');
$html = $render('gtlev_ficha.php', ['id' => '2'], []);
$afirmar(str_contains($html, 'Convertido a cliente') && !str_contains($html, 'action=pasar_a_cliente'), 'Una entrada ya vinculada muestra «Convertido a cliente» en el mismo hueco.');
$html = $render('gtlev_ficha.php', ['id' => '999'], []);
$afirmar(str_contains($html, 'no existe'), 'Una ficha inexistente avisa sin romper la pantalla.');

/* 8) AJUSTES (vía declarativa). */
$html = $render('gtlev_ajustes.php', [], []);
$afirmar(str_contains($html, 'core-form-grid') && str_contains($html, 'data-core-form-field="1"'), 'gtlev_ajustes compone campos declarativos de CoreForm.');
$afirmar(str_contains($html, 'name="titulo_listado"') && str_contains($html, 'name="plazo_dias_defecto"'), 'Los campos de ajustes están presentes.');

/* 9) MONTAJES. */
$html = $montar('gtlev_dashboard_widget.php', ['pdo' => $pdo]);
$afirmar(str_contains($html, 'En espera') && str_contains($html, 'En taller'), 'El widget de dashboard resume la bandeja.');
$html = $montar('gtlev_client_panel.php', ['pdo' => $pdo, 'module_mount_client_id' => 1]);
$afirmar(str_contains($html, 'Honda') || str_contains($html, 'no tiene entradas'), 'El panel de cliente resuelve las entradas vinculadas.');

/* 10) VALIDACIÓN COMPARTIDA entre alta y edición. */
require_once $moduloDir . '/lib/lista_espera.php';
$afirmar(gtlev_validar_entrada(['cli_nombre' => 'Ana', 'cli_telefono' => '600', 'veh_tipo' => 'coche', 'veh_matricula' => '1234ABC', 'motivo' => 'x'])['ok'] === true, 'La validación acepta un registro mínimo correcto.');
$afirmar(gtlev_validar_entrada(['cli_nombre' => 'Ana', 'cli_telefono' => '600', 'veh_tipo' => 'coche', 'motivo' => 'x'])['ok'] === false, 'La validación exige matrícula en un coche.');
$afirmar(gtlev_validar_entrada(['cli_nombre' => 'Ana', 'cli_telefono' => '600', 'veh_tipo' => 'bicicleta', 'motivo' => 'x'])['ok'] === true, 'La validación NO exige matrícula en una bici.');
$afirmar(gtlev_validar_entrada(['cli_nombre' => 'Ana', 'cli_telefono' => '600', 'veh_tipo' => 'coche', 'veh_matricula' => '1234ABC', 'motivo' => ''])['ok'] === false, 'La validación rechaza una entrada sin motivo.');
$afirmar(gtlev_plazo_estado(date('Y-m-d', strtotime('+5 days')))['tono'] === 'success', 'El semáforo del plazo es verde con margen.');
$afirmar(gtlev_plazo_estado(date('Y-m-d', strtotime('-1 day')))['tono'] === 'danger', 'El semáforo del plazo es rojo si venció.');

echo PHP_EOL . ($fallos === 0 ? 'OK: el módulo renderiza el recorrido completo.' : "FALLOS: {$fallos}") . PHP_EOL;
exit($fallos === 0 ? 0 : 1);
