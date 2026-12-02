<?php
/**
 * CAPTACIÓN DE VEHÍCULOS · dup_check.
 *
 * Motor de la detección de duplicados EN VIVO del formulario (BUILD_SPEC §3.2).
 * Recibe lo que el comercial lleva tecleado (teléfonos, matrícula, bastidor,
 * email, nombre, población y URL del anuncio), se lo pasa tal cual a
 * `cv_dup_buscar()` — el motor vive en includes/dominio.php y aquí NO se
 * reimplementa nada — y devuelve en JSON todo lo que el panel necesita pintar:
 *
 *  - `candidatos`: por cada coincidencia, id, matrícula, marca y modelo,
 *    plataforma de origen, estado actual, comercial y fecha de asignación,
 *    fecha y resultado del último contacto, nivel, porcentaje y motivo;
 *  - `contactos` (solo nivel `archivo`): los 3 últimos contactos registrados,
 *    para que el nuevo comercial no repita el mismo enfoque;
 *  - `umbrales` aplicados (configurables en cv_settings);
 *  - `cliente`: cliente del CRM con ese teléfono (`cv_cliente_por_telefono`).
 *
 * Además deja constancia en `cv_duplicados` de los bloqueos y avisos MOSTRADOS,
 * agrupando por captación + campo + usuario + día para no llenar la tabla con
 * una fila por pulsación de tecla.
 *
 * Solo lee: no crea ni modifica captaciones.
 */
require_once __DIR__ . '/_guard.php';
$guard = capt_action_bootstrap(__FILE__, ['capt_form.ver'], ['GET', 'POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/dominio.php';

$pdo = $GLOBALS['pdo'];
$in  = $_POST + $_GET;

$excluirId = (int)($in['id'] ?? 0);
$datos = [
    'tel1'      => (string)($in['tel1'] ?? ''),
    'tel2'      => (string)($in['tel2'] ?? ''),
    'matricula' => (string)($in['matricula'] ?? ''),
    'vin'       => (string)($in['vin'] ?? ''),
    'nombre'    => (string)($in['nombre'] ?? ''),
    'email'     => (string)($in['email'] ?? ''),
    'poblacion' => (string)($in['poblacion'] ?? ''),
    'url'       => (string)($in['url'] ?? ''),
];

$umbrales = cv_dup_umbrales();
$cands    = cv_dup_buscar($datos, $excluirId > 0 ? $excluirId : null);

// ── Registro de lo mostrado (una fila por captación+campo+usuario+día) ───────
/** ¿Ya se registró hoy este mismo aviso para este usuario? */
$yaRegistrado = function (int $captacionId, string $campo, string $resultado) use ($pdo): bool {
    try {
        $st = $pdo->prepare('SELECT COUNT(*) FROM cv_duplicados
                              WHERE captacion_id = ? AND campo = ? AND usuario_id = ? AND resultado = ?
                                AND created_at >= ?');
        $st->execute([$captacionId, $campo, cv_current_user_id(), $resultado, cv_today() . ' 00:00:00']);
        return (int)$st->fetchColumn() > 0;
    } catch (Throwable $e) { return true; }   // ante la duda, no duplicar filas
};

$valorDe = function (string $campo) use ($datos): string {
    switch ($campo) {
        case 'matricula':   return $datos['matricula'];
        case 'vin':         return $datos['vin'];
        case 'prop_tel1':   return $datos['tel1'] !== '' ? $datos['tel1'] : $datos['tel2'];
        case 'prop_tel2':   return $datos['tel2'];
        case 'prop_email':  return $datos['email'];
        case 'prop_nombre': return $datos['nombre'];
        case 'anuncio_url': return $datos['url'];
    }
    return '';
};

$out      = [];
$niveles  = ['bloqueo' => 0, 'aviso' => 0, 'archivo' => 0, 'libre' => 0];

foreach ($cands as $cand) {
    $c     = $cand['captacion'];
    $id    = (int)$c['id'];
    $nivel = (string)$cand['nivel'];
    $niveles[$nivel] = ($niveles[$nivel] ?? 0) + 1;

    $fila = [
        'id'            => $id,
        'nivel'         => $nivel,
        'pct'           => (int)$cand['pct'],
        'campo'         => (string)$cand['campo'],
        'motivo'        => (string)$cand['motivo'],
        'matricula'     => (string)($c['matricula'] ?? ''),
        'marca'         => (string)($c['marca'] ?? ''),
        'modelo'        => (string)($c['modelo'] ?? ''),
        'anio'          => $c['anio'] !== null && $c['anio'] !== '' ? (int)$c['anio'] : null,
        'vehiculo'      => trim((string)($c['marca'] ?? '') . ' ' . (string)($c['modelo'] ?? '')),
        'plataforma'    => (string)($c['plataforma'] ?? ''),
        'plataforma_label' => cv_opt_label('plataforma', (string)($c['plataforma'] ?? ''), 'Sin plataforma'),
        'estado'        => (string)($c['estado'] ?? ''),
        'estado_label'  => cv_opt_label('estado', (string)($c['estado'] ?? '')),
        // Chip de color del estado, ya montado por el servidor (el paso previo
        // del alta lo inyecta tal cual; el HTML sale de cv_opt_badge, escapado).
        'estado_badge'  => cv_opt_badge('estado', (string)($c['estado'] ?? '')),
        'comercial_id'  => (int)($c['comercial_id'] ?? 0),
        'comercial'     => (string)($c['comercial_nombre'] ?: ((int)($c['comercial_id'] ?? 0) > 0 ? cv_user_name((int)$c['comercial_id']) : 'sin comercial asignado')),
        'es_mia'        => (int)($c['comercial_id'] ?? 0) === cv_current_user_id(),
        'asignado_en'   => cv_date_es((string)($c['asignado_en'] ?? '') ?: (string)($c['created_at'] ?? '')),
        'alta'          => cv_date_es((string)($c['created_at'] ?? '')),
        'archivado_en'  => cv_date_es((string)($c['archivado_en'] ?? '')),
        'archivado_tipo'=> (string)($c['archivado_tipo'] ?? ''),
        'liberado_en'   => cv_date_es((string)($c['liberado_en'] ?? '')),
        'ultimo_contacto'           => cv_date_es((string)($c['ultimo_contacto_at'] ?? '')),
        'ultimo_contacto_resultado' => (string)($c['ultimo_contacto_resultado'] ?? '') !== ''
            ? cv_opt_label('contacto_resultado', (string)$c['ultimo_contacto_resultado'])
            : 'sin registrar',
        'ficha_url'     => 'router.php?view=capt_ficha&id=' . $id,
        'contactos'     => [],
    ];
    // Claves añadidas para el paso previo del alta (1.5.2). Se AÑADEN, no
    // sustituyen: `comercial` sigue diciendo «sin comercial asignado» para los
    // consumidores antiguos, y `comercial_label` dice «Sin asignar», que es lo
    // que pide la tarjeta de «Este propietario ya está registrado».
    $fila['tiene_comercial'] = ((int)($c['comercial_id'] ?? 0) > 0 || (string)($c['comercial_nombre'] ?? '') !== '');
    $fila['comercial_label'] = $fila['tiene_comercial'] ? (string)$fila['comercial'] : 'Sin asignar';
    $fila['asignado_en_label'] = ($fila['asignado_en'] !== '' && $fila['asignado_en'] !== '—')
        ? (string)$fila['asignado_en'] : 'sin fecha de asignación';

    // Resumen de los últimos contactos: lo que necesita quien reactiva una
    // captación del archivo para no repetir el mismo enfoque.
    if ($nivel === 'archivo') {
        try {
            $st = $pdo->prepare('SELECT fecha, tipo, resultado, notas, usuario FROM cv_contactos
                                  WHERE captacion_id = ? ORDER BY fecha DESC, id DESC LIMIT 3');
            $st->execute([$id]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $ct) {
                $fila['contactos'][] = [
                    'fecha'     => cv_date_es((string)($ct['fecha'] ?? '')),
                    'tipo'      => cv_opt_label('contacto_tipo', (string)($ct['tipo'] ?? '')),
                    'resultado' => cv_opt_label('contacto_resultado', (string)($ct['resultado'] ?? '')),
                    'notas'     => mb_substr(trim((string)($ct['notas'] ?? '')), 0, 180),
                    'usuario'   => (string)($ct['usuario'] ?? ''),
                ];
            }
        } catch (Throwable $e) { $fila['contactos'] = []; }
    }

    // Constancia del bloqueo / aviso mostrado (alimenta el ranking y el panel
    // de duplicados del administrador).
    if ($nivel === 'bloqueo' || $nivel === 'aviso') {
        $resultado = $nivel === 'bloqueo' ? 'bloqueado' : 'aviso';
        if (!$yaRegistrado($id, (string)$cand['campo'], $resultado)) {
            cv_dup_registrar($id, (string)$cand['campo'], $valorDe((string)$cand['campo']),
                             (int)$cand['pct'], $resultado, null, (string)$fila['comercial']);
        }
    }

    $out[] = $fila;
}

// ── ¿Es ya un cliente del CRM? ──────────────────────────────────────────────
// `cliente_buscado` dice si de verdad se ha podido buscar (hacía falta un
// teléfono con dígitos suficientes): solo entonces el formulario puede afirmar
// que el propietario NO está todavía en Clientes y ofrecer darlo de alta.
$colNombre = cv_clients_col(['name', 'nombre', 'razon_social', 'full_name']) ?? 'name';
$cliente   = null;
$buscado   = false;
foreach ([$datos['tel1'], $datos['tel2']] as $tel) {
    if (trim($tel) === '') continue;
    if (strlen(cv_norm_tel($tel)) < 6) continue;
    $buscado = true;
    $cli = cv_cliente_por_telefono($tel);
    if ($cli) {
        $nombreCli = cv_client_nombre_fila($cli);
        if ($nombreCli === '') $nombreCli = (string)($cli[$colNombre] ?? ('Cliente #' . (int)($cli['id'] ?? 0)));
        $cliente = [
            'id'          => (int)($cli['id'] ?? 0),
            'nombre'      => $nombreCli,
            // Ficha del cliente, no el listado (cv_cliente_url).
            'url'         => cv_cliente_url((int)($cli['id'] ?? 0)),
            'cliente_url' => cv_cliente_url((int)($cli['id'] ?? 0)),
            // Datos del propietario tal y como están en Clientes: al vincular,
            // el formulario los vuelca en el bloque Propietario en vez de hacer
            // teclear otra vez lo que el CRM ya sabe.
            'datos'       => cv_client_datos_captacion($cli),
        ];
        break;
    }
}

return cv_action_respond([
    'ok'         => true,
    'candidatos' => $out,
    'niveles'    => $niveles,
    'total'      => count($out),
    'umbrales'   => $umbrales,
    'cliente'         => $cliente,
    'cliente_buscado' => $buscado,
    'es_admin'        => cv_es_admin(),
]);
