<?php
/**
 * CAPTACIÓN DE VEHÍCULOS · inventario_preflight (BUILD_SPEC §3.4).
 *
 * Comprueba, ANTES de tocar nada, que la captación se puede pasar al módulo de
 * Inventario (flota):
 *  - estado «Cerrada · Comprada» (si no, se devuelve el aviso literal);
 *  - matrícula; marca, modelo, año y km; precio final acordado;
 *  - documentos exigidos: NO están cableados a mano, salen de
 *    cv_doc_items.obligatorio_inventario a través de cv_doc_progreso()
 *    (permiso de circulación, ficha técnica y contrato de compraventa firmado
 *    en la configuración por defecto);
 *  - cargas canceladas (justificante entregado) o marcadas como no aplicables;
 *  - al menos una foto.
 *
 * Si todo está correcto devuelve además el MAPA DE CAMPOS A VOLCAR para la
 * pantalla de confirmación a dos columnas: una fila por campo REAL, con la
 * columna de fl_vehiculos a la que va (mapeo 1:1, ver
 * includes/inventario_map.php — el mismo que ejecuta inventario_push).
 *
 * Devuelve cv_action_respond({ok, faltan, campos, ...}).
 */
require_once __DIR__ . '/_guard.php';
$guard = capt_action_bootstrap(__FILE__, ['capt_ficha.editar'], ['GET', 'POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/dominio.php';

$pdo = $GLOBALS['pdo'];

require_once __DIR__ . '/../includes/inventario_map.php';

$id = (int)($_POST['id'] ?? $_GET['id'] ?? 0);
$c  = $id > 0 ? cv_captacion($id) : null;
if (!$c) {
    return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'La captación no existe o fue eliminada.']);
}

if (!cv_module_active('flota')) {
    return cv_action_respond([
        'ok'          => false,
        'type'        => 'error',
        'disponible'  => false,
        'captacion_id'=> $id,
        'faltan'      => [],
        'msg'         => 'El módulo de Inventario no está disponible: actívalo en Ajustes → Módulos para poder pasar '
                       . 'el vehículo al inventario.',
    ]);
}

if ((string)($c['estado'] ?? '') !== 'comprada') {
    return cv_action_respond([
        'ok'           => false,
        'type'         => 'error',
        'disponible'   => true,
        'captacion_id' => $id,
        'faltan'       => [],
        // Marca para que la ficha pueda ofrecer cerrar la compra en el momento
        // en vez de dejar al usuario sin salida (el requisito no se relaja).
        'estado_requerido' => true,
        'estado_actual'    => cv_opt_label('estado', (string)($c['estado'] ?? '')),
        'msg'          => 'Para pasar el vehículo a inventario, la captación debe estar en estado Cerrada - Comprada.'
                        . ' Ahora está en «' . cv_opt_label('estado', (string)($c['estado'] ?? '')) . '».',
    ]);
}

if ((int)($c['inventario_vehiculo_id'] ?? 0) > 0) {
    return cv_action_respond([
        'ok'            => false,
        'type'          => 'error',
        'disponible'    => true,
        'captacion_id'  => $id,
        'ya_volcada'    => true,
        'vehiculo_id'   => (int)$c['inventario_vehiculo_id'],
        'url'           => 'router.php?view=flota_vehiculo&id=' . (int)$c['inventario_vehiculo_id'],
        'faltan'        => [],
        'msg'           => 'Esta captación ya se volcó al inventario el ' . cv_datetime_es((string)($c['volcado_en'] ?? ''))
                         . ' (vehículo #' . (int)$c['inventario_vehiculo_id'] . '). No se puede repetir el volcado.',
    ]);
}

// ── Comprobaciones ──────────────────────────────────────────────────────────
// Criterios en includes/inventario_map.php: preflight y push comparten los
// MISMOS (si divergen, el usuario ve «todo listo» y el push falla después).
// Ya vienen sin repeticiones (el checklist podría tener ítems duplicados en
// instalaciones antiguas sin índice único en cv_doc_items.clave).
$faltan = cv_inventario_faltan($c, $pdo);

$stF = $pdo->prepare('SELECT COUNT(*) FROM cv_fotos WHERE captacion_id = ?');
$stF->execute([$id]);
$nFotos = (int)$stF->fetchColumn();

if ($faltan) {
    return cv_action_respond([
        'ok'           => false,
        'type'         => 'error',
        'disponible'   => true,
        'captacion_id' => $id,
        'faltan'       => $faltan,
        'msg'          => 'Todavía no se puede pasar al inventario: falta' . (count($faltan) === 1 ? ' ' : 'n ')
                        . count($faltan) . ' dato' . (count($faltan) === 1 ? '' : 's') . ' obligatorio'
                        . (count($faltan) === 1 ? '' : 's') . '.',
    ]);
}

$stD = $pdo->prepare('SELECT COUNT(*) FROM cv_documentos WHERE captacion_id = ? AND path IS NOT NULL AND path <> \'\'');
$stD->execute([$id]);

$mapa = cv_inventario_mapa($c);

// ── ¿El Inventario está migrado? ────────────────────────────────────────────
// Si a fl_vehiculos le faltan columnas de la migración 2026-07-29 se intentan
// crear aquí mismo (idempotente) y, si alguna no se puede crear, la pantalla de
// confirmación lo dice ANTES de que el usuario confirme. Nunca impide el
// volcado: el push escribirá lo que quepa y avisará igual.
$destinos = [];
foreach ($mapa as $m) $destinos[] = (string)$m['destino'];
$esquema = cv_flota_asegurar_columnas($pdo, $destinos);
$colsFaltantes = $esquema['sin_esquema'] ? [] : $esquema['faltantes'];
$etiqFaltantes = $colsFaltantes ? cv_flota_etiquetas_columnas($c, $colsFaltantes) : [];
$avisos = [];
if ($etiqFaltantes) {
    $n = count($etiqFaltantes);
    $avisos[] = 'Atención: ' . $n . ' dato' . ($n === 1 ? '' : 's') . ' no se '
              . ($n === 1 ? 'copiará' : 'copiarán') . ' porque faltan columnas en el módulo de Inventario: '
              . implode(', ', $etiqFaltantes) . '. El vehículo se creará igualmente. Para copiarlo todo, '
              . 'ejecuta la migración flota/db/migrate-2026-07-29-captacion.'
              . (cv_is_mysql($pdo) ? 'mysql' : 'sqlite') . '.sql';
}

return cv_action_respond([
    'ok'                 => true,
    'disponible'         => true,
    'captacion_id'       => $id,
    'faltan'             => [],
    'campos'             => $mapa,
    'fotos'              => $nFotos,
    'documentos'         => (int)$stD->fetchColumn(),
    'titulo'             => cv_captacion_label($c),
    'columnas_faltantes' => $colsFaltantes,
    'columnas_creadas'   => $esquema['creadas'],
    'avisos'             => $avisos,
    'msg'                => $avisos
        ? 'Puedes continuar, pero revisa el aviso: ' . implode(' ', $avisos)
        : 'Todo listo: revisa los datos y confirma para crear el vehículo en el inventario.',
]);
