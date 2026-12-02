<?php
/**
 * CAPTACIÓN DE VEHÍCULOS · telefono_check (1.5.9).
 *
 * ¿Está este teléfono ya en el sistema? Endpoint ÚNICO y compartido por los
 * tres caminos por los que se colaba un duplicado sin que nadie viera el aviso:
 *
 *   - la bandeja «Scrapeados» («Pasar a captación» y «Asignar», fila suelta o
 *     selección múltiple),
 *   - el alta de captación (paso previo «Comprobar» y comprobación en vivo),
 *   - el paso del propietario a Clientes desde la ficha.
 *
 * NO reimplementa nada: llama a `cv_telefono_registrado()` (includes/dominio.php),
 * que es la regla única del módulo — busca en `cv_captaciones` por
 * `prop_tel1_norm`/`prop_tel2_norm` incluidas archivadas, liberadas y las de la
 * bandeja, y además en los clientes del CRM. Aquí solo se APLANA su salida a lo
 * que el pop-up necesita pintar (quién lo gestiona, desde cuándo, estado,
 * vehículo, plataforma, último contacto y enlace a la ficha).
 *
 * Permiso `capt_panel.ver`: lo consultan todos los perfiles que ven captaciones,
 * no solo quien puede crearlas.
 *
 * Entrada:  tel=600112233            (uno)
 *           tels[]=600112233&tels[]=… (varios; también admite tels="a,b,c")
 *           excluir_id=N             (captación que NO cuenta: la que se edita)
 * Salida:   { ok, resultados: [ … ], registrados, total }
 *
 * Solo lee: no crea ni modifica nada.
 */
require_once __DIR__ . '/_guard.php';
$guard = capt_action_bootstrap(__FILE__, ['capt_panel.ver'], ['GET', 'POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/dominio.php';

$in = $_POST + $_GET;

// ── Teléfonos pedidos (uno, array o lista separada por comas) ───────────────
$brutos = [];
foreach (['tel', 'tels', 'telefono', 'telefonos'] as $clave) {
    if (!isset($in[$clave])) continue;
    $v = $in[$clave];
    if (is_array($v)) { foreach ($v as $x) $brutos[] = (string)$x; }
    else               { foreach (preg_split('/[,;]/', (string)$v) ?: [] as $x) $brutos[] = (string)$x; }
}

// Exclusión general (la captación que se está editando) y, opcionalmente, una
// exclusión POR TELÉFONO en el mismo orden que `tels`: la bandeja de
// Scrapeados asigna filas que YA son captaciones y tienen que excluirse a sí
// mismas, o cada teléfono coincidiría consigo mismo y avisaría siempre.
$excluirId = (int)($in['excluir_id'] ?? ($in['id'] ?? 0));
$excluirId = $excluirId > 0 ? $excluirId : null;

$excluirPorTel = [];
foreach (['excluir', 'excluir_ids'] as $clave) {
    if (!isset($in[$clave]) || !is_array($in[$clave])) continue;
    foreach (array_values($in[$clave]) as $i => $x) $excluirPorTel[$i] = (int)$x;
    break;
}

$nivelLabel = [
    'bloqueo' => 'Se está trabajando ahora',
    'aviso'   => 'Ya es cliente del CRM',
    'archivo' => 'Existe archivada',
    'libre'   => 'Existe liberada',
];

$resultados = [];
$vistos     = [];
$registrados = 0;

foreach ($brutos as $pos => $bruto) {
    $bruto = trim($bruto);
    if ($bruto === '') continue;
    $norm = cv_norm_tel($bruto);
    if ($norm === '' || strlen($norm) < 6) continue;      // no es un teléfono comprobable
    if (isset($vistos[$norm])) continue;                  // el mismo número dos veces = una sola respuesta
    $vistos[$norm] = true;

    $excl = $excluirId;
    if (isset($excluirPorTel[$pos]) && $excluirPorTel[$pos] > 0) $excl = $excluirPorTel[$pos];

    $det = cv_telefono_registrado($bruto, $excl);

    if ($det === null) {
        $resultados[] = [
            'tel'        => $bruto,
            'telefono'   => $bruto,
            'tel_norm'   => $norm,
            'registrado' => false,
            'nivel'      => 'libre_total',
            'nivel_label'=> 'Libre',
        ];
        continue;
    }

    $registrados++;
    $c   = is_array($det['captacion'] ?? null) ? $det['captacion'] : null;
    $cid = $c ? (int)($c['id'] ?? 0) : 0;

    $vehiculo = $c ? trim((string)($c['marca'] ?? '') . ' ' . (string)($c['modelo'] ?? '')) : '';
    $enBandeja = $c ? ((int)($c['asignacion_pendiente'] ?? 0) === 1) : false;
    $comercial = trim((string)($det['comercial'] ?? ''));
    if ($comercial === '' && (int)($det['comercial_id'] ?? 0) > 0) {
        $comercial = cv_user_name((int)$det['comercial_id']);
    }

    $ultimo = '';
    if (is_array($det['ultimo_contacto'] ?? null)) {
        $ultimo = cv_date_es((string)($det['ultimo_contacto']['fecha'] ?? ''));
        $res    = (string)($det['ultimo_contacto']['resultado'] ?? '');
        if ($res !== '') $ultimo .= ' · ' . cv_opt_label('contacto_resultado', $res);
    }

    $cliente = null;
    if (is_array($det['cliente'] ?? null) && (int)($det['cliente']['id'] ?? 0) > 0) {
        $cliId   = (int)$det['cliente']['id'];
        $cliente = [
            'id'     => $cliId,
            'nombre' => (string)($det['cliente']['nombre'] ?? '') !== ''
                            ? (string)$det['cliente']['nombre'] : cv_client_name($cliId),
            'url'    => cv_cliente_url($cliId),
        ];
    }

    // Coincidencia SOLO con un cliente del CRM (no hay captación): el pop-up
    // tiene que decir que es un contacto ya dado de alta, no «sin asignar».
    $soloCliente = ($c === null && $cliente !== null);

    $resultados[] = [
        'tel'              => $bruto,
        'telefono'         => $bruto,
        'tel_norm'         => $norm,
        'registrado'       => true,
        'nivel'            => (string)$det['nivel'],
        'nivel_label'      => $nivelLabel[(string)$det['nivel']] ?? 'Ya registrado',
        'captacion_id'     => $cid,
        'en_bandeja'       => $enBandeja,
        'comercial'        => $comercial,
        'comercial_id'     => (int)($det['comercial_id'] ?? 0),
        'comercial_label'  => $comercial !== ''
                                ? $comercial
                                : ($soloCliente
                                    ? 'Contacto ya dado de alta en Clientes'
                                    : ($enBandeja ? 'Sin asignar (bandeja de Scrapeados)' : 'Sin asignar')),
        'es_mia'           => (int)($det['comercial_id'] ?? 0) === cv_current_user_id()
                              && (int)($det['comercial_id'] ?? 0) > 0,
        'desde'            => $soloCliente ? 'ya dado de alta' : cv_date_es((string)($det['desde'] ?? '')),
        'desde_iso'        => (string)($det['desde'] ?? ''),
        'estado'           => (string)($det['estado'] ?? ''),
        'estado_label'     => $soloCliente ? 'Cliente del CRM' : (string)($det['estado_label'] ?? '—'),
        'vehiculo'         => $vehiculo,
        'matricula'        => $c ? (string)($c['matricula'] ?? '') : '',
        'plataforma'       => $c ? (string)($c['plataforma'] ?? '') : '',
        'plataforma_label' => $c ? cv_opt_label('plataforma', (string)($c['plataforma'] ?? ''), 'Sin plataforma') : '—',
        'ultimo_contacto'  => $ultimo !== '' ? $ultimo : 'sin registrar',
        'nombre'           => $c ? (string)($c['prop_nombre'] ?? '') : (string)($cliente['nombre'] ?? ''),
        'archivada'        => $c ? ((string)($c['archivado_en'] ?? '') !== '') : false,
        'liberada'         => $c ? ((string)($c['liberado_en'] ?? '') !== '') : false,
        'total'            => (int)($det['total'] ?? 0),
        'ficha_url'        => $cid > 0 ? 'router.php?view=capt_ficha&id=' . $cid : '',
        'cliente'          => $cliente,
        'cliente_id'       => (int)($cliente['id'] ?? 0),
        'cliente_url'      => (string)($cliente['url'] ?? ''),
    ];
}

return cv_action_respond([
    'ok'          => true,
    'resultados'  => $resultados,
    'total'       => count($resultados),
    'registrados' => $registrados,
    'hay'         => $registrados > 0,
]);
