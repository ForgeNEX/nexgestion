<?php
/**
 * CAPTACIÓN DE VEHÍCULOS · datos de demostración para el preview.
 *
 * Idempotente: se protege con la marca `cv_seed_version` en cv_settings, no con
 * un COUNT (los agentes y las pruebas dejan y borran captaciones sueltas, así
 * que un COUNT volvería a sembrar por sorpresa). Solo se ejecuta en el entorno
 * de preview; en producción el core nunca invoca este fichero.
 *
 * Siembra: 5 comerciales, 16 captaciones repartidas por todos los estados
 * (incluidas 2 archivadas por inactividad y 1 liberada), historial de contactos,
 * checklist de documentación, fotos SVG generadas a disco, notas, auditoría,
 * intentos de duplicado bloqueados y una solicitud de traspaso pendiente.
 */

/** @var PDO $pdo */
$pdo = $pdo ?? $GLOBALS['pdo'];
require_once __DIR__ . '/../includes/dominio.php';

$cvSeedVersion = '1';
try {
    $st = $pdo->prepare('SELECT valor FROM cv_settings WHERE clave = ?');
    $st->execute(['cv_seed_version']);
    if ((string)$st->fetchColumn() === $cvSeedVersion) return;
} catch (Throwable $e) { return; }

$ahora = cv_now();
$hoy   = cv_today();
$dias  = static fn(int $n, string $fmt = 'Y-m-d H:i:s'): string
    => date($fmt, strtotime($hoy . ' 12:00:00') - $n * 86400);

// ── Comerciales ────────────────────────────────────────────────────────────
$comerciales = [];
foreach ([
    ['Rocío Salas',      'rocio.salas@concesionario.local'],
    ['Miguel Ordóñez',   'miguel.ordonez@concesionario.local'],
    ['Nerea Villalba',   'nerea.villalba@concesionario.local'],
    ['Iván Cabrera',     'ivan.cabrera@concesionario.local'],
] as [$nombre, $email]) {
    $st = $pdo->prepare('SELECT id FROM users WHERE email = ?');
    $st->execute([$email]);
    $id = (int)$st->fetchColumn();
    if (!$id) {
        $pdo->prepare('INSERT INTO users (name, email, is_admin, created_at) VALUES (?,?,0,?)')
            ->execute([$nombre, $email, $ahora]);
        $id = (int)$pdo->lastInsertId();
    }
    $comerciales[] = ['id' => $id, 'nombre' => $nombre];
}
$admin = ['id' => 1, 'nombre' => 'Admin Preview'];

// ── Fotos SVG a disco (un coche estilizado con color por matrícula) ─────────
// Fuera del paquete del módulo (contrato del core): almacén del core si existe, si no un tmp del sistema.
$dirFotos = function_exists('app_module_upload_dir') ? app_module_upload_dir('captacion_vehiculos', 'fotos') : sys_get_temp_dir() . '/nex_preview/captacion_vehiculos/fotos';
if (!is_dir($dirFotos)) @mkdir($dirFotos, 0775, true);
$svgCoche = static function (string $matricula, string $color, string $rotulo): string {
    return '<svg xmlns="http://www.w3.org/2000/svg" width="640" height="420" viewBox="0 0 640 420">'
         . '<rect width="640" height="420" fill="#eef2f7"/>'
         . '<rect y="300" width="640" height="120" fill="#dde4ee"/>'
         . '<path d="M110 300 L150 210 Q160 190 185 188 L440 188 Q470 190 486 214 L530 300 Z" fill="' . $color . '"/>'
         . '<path d="M180 205 L200 255 L310 255 L310 205 Z" fill="#cfe2f5" opacity="0.95"/>'
         . '<path d="M330 205 L330 255 L455 255 L425 210 Q420 205 412 205 Z" fill="#cfe2f5" opacity="0.95"/>'
         . '<rect x="100" y="292" width="440" height="26" rx="13" fill="' . $color . '"/>'
         . '<circle cx="185" cy="318" r="38" fill="#2b3440"/><circle cx="185" cy="318" r="17" fill="#9aa7b5"/>'
         . '<circle cx="455" cy="318" r="38" fill="#2b3440"/><circle cx="455" cy="318" r="17" fill="#9aa7b5"/>'
         . '<rect x="235" y="348" width="170" height="34" rx="6" fill="#ffffff" stroke="#94a3b8"/>'
         . '<rect x="235" y="348" width="24" height="34" rx="6" fill="#1d4ed8"/>'
         . '<text x="330" y="372" font-family="Arial,Helvetica,sans-serif" font-size="21" font-weight="bold" text-anchor="middle" fill="#0f172a">'
         . htmlspecialchars($matricula, ENT_QUOTES) . '</text>'
         . '<text x="320" y="60" font-family="Arial,Helvetica,sans-serif" font-size="26" font-weight="bold" text-anchor="middle" fill="#334155">'
         . htmlspecialchars($rotulo, ENT_QUOTES) . '</text>'
         . '<text x="320" y="90" font-family="Arial,Helvetica,sans-serif" font-size="14" text-anchor="middle" fill="#64748b">'
         . 'Foto de demostración · Captación de vehículos</text>'
         . '</svg>';
};

// ── Captaciones ────────────────────────────────────────────────────────────
// [matrícula, marca, modelo, versión, año, km, combustible, cambio, cv, color,
//  etiqueta, plataforma, provincia, población, propietario, tel, email, tipo,
//  estado, prioridad, pedido, valoración, mercado, reacond, venta_est, final,
//  días desde la captación, días desde el último contacto, comercial, archivada]
$datos = [
    ['4721 KDR', 'Seat',       'León',      '1.5 TSI Style',        2019,  78500, 'gasolina', 'manual',     150, '#b91c1c', 'c',   'wallapop',      'Sevilla', 'Dos Hermanas',  'Manuel Ortega Ruiz',      '600 145 872', 'manuel.ortega@gmail.com',  'compra_directa', 'negociando',    'alta',  13500, 11800, 12900, 600, 15400, null,  9,  2, 0, false],
    ['8365 LMN', 'Volkswagen', 'Golf',      '2.0 TDI Advance',      2018, 132000, 'diesel',   'manual',     150, '#1e3a8a', 'c',   'milanuncios',   'Sevilla', 'Sevilla',       'Carmen Delgado Pino',     '655 320 114', 'c.delgado@hotmail.com',    'compra_directa', 'inspeccionada', 'media', 11900, 10200, 11100, 950, 13900, null, 14,  4, 1, false],
    ['2094 MPT', 'Renault',    'Clio',      'TCe Zen',              2021,  41200, 'gasolina', 'manual',      90, '#0f766e', 'c',   'coches_net',    'Huelva',  'Huelva',        'José Antonio Marín',      '699 887 210', null,                       'compra_directa', 'contactada',    'media',  9800,  8500,  9200, 350, 11200, null,  5,  1, 2, false],
    ['1120 JZH', 'BMW',        'Serie 3',   '320d xDrive',          2017, 168000, 'diesel',   'automatico', 190, '#111827', 'c',   'autoscout24',   'Cádiz',   'Jerez',         'Francisco Barrera Gil',   '661 402 933', 'fbarrera@gmail.com',       'compra_directa', 'oferta',        'alta',  15900, 13500, 14800, 1800, 18500, null, 21,  6, 0, false],
    ['7743 NBK', 'Toyota',     'Corolla',   '1.8 HSD Advance',      2022,  29800, 'hibrido',  'automatico', 122, '#f8fafc', 'eco', 'facebook',      'Sevilla', 'Alcalá de Guadaíra', 'Lucía Ramos Herrera','677 129 540', 'lucia.rh@outlook.es',      'compra_directa', 'comprada',      'alta',  19500, 17800, 18900, 400, 21900, 18200, 33, 11, 1, false],
    ['5518 KLP', 'Peugeot',    '208',       '1.2 PureTech Allure',  2020,  55400, 'gasolina', 'manual',     100, '#0369a1', 'c',   'wallapop',      'Sevilla', 'Utrera',        'Antonio Jiménez Vega',    '622 774 018', null,                       'deposito_venta', 'negociando',    'media', 10500,  9400, 10100, 500, 12300, null, 18,  3, 2, false],
    ['9032 LTV', 'Audi',       'A4 Avant',  '2.0 TDI S line',       2016, 195000, 'diesel',   'automatico', 190, '#334155', 'c',   'concesionario', 'Málaga',  'Málaga',        'Rafael Suárez Cano',      '644 019 275', 'rsuarez@empresa.es',       'compra_directa', 'rechazada',     'baja',  13900, 10500, 11800, 3200, 15900, null, 46, 28, 0, false],
    ['3387 MRC', 'Dacia',      'Sandero',   'Stepway Essential',    2021,  38900, 'glp',      'manual',     100, '#c2410c', 'c',   'milanuncios',   'Sevilla', 'Écija',         'Pilar Nieto Ramírez',     '688 553 901', null,                       'compra_directa', 'cita',          'media',  9200,  8300,  8900, 250, 10900, null,  3,  1, 3, false],
    ['6614 NDF', 'Mercedes',   'Clase A',   'A 180 d AMG Line',     2019,  87300, 'diesel',   'automatico', 116, '#0f172a', 'c',   'instagram',     'Sevilla', 'Sevilla',       'Álvaro Bermúdez Soto',    '611 208 447', 'a.bermudez@gmail.com',     'intermediacion', 'nueva',         'alta',  18900, 16500, 17800, 900, 21500, null,  1,  0, 3, false],
    ['2276 JYB', 'Ford',       'Focus',     '1.0 EcoBoost Trend',   2016, 142000, 'gasolina', 'manual',     125, '#155e75', 'c',   'whatsapp',      'Sevilla', 'Mairena del Aljarafe', 'Rosa María Cid','654 330 812', null,                       'compra_directa', 'contactada',    'baja',   6900,  5800,  6400, 800,  8300, null,  7,  5, 2, false],
    ['8890 MKS', 'Kia',        'Sportage',  '1.6 CRDi Drive',       2020,  69800, 'diesel',   'manual',     115, '#7c2d12', 'c',   'subasta',       'Córdoba', 'Córdoba',       'Grupo Automoción Sur SL', '957 220 118', 'flota@automocionsur.es',   'compra_directa', 'comprada',      'media', 17500, 15900, 16800, 1100, 19900, 16400, 52, 20, 1, false],
    ['4409 LGD', 'Opel',       'Corsa',     '1.2 Edition',          2019,  61500, 'gasolina', 'manual',      75, '#be123c', 'c',   'wallapop',      'Sevilla', 'Los Palacios',  'Juan Carlos Prieto Luna', '633 921 004', null,                       'compra_directa', 'inspeccionada', 'media',  8400,  7300,  7900, 450,  9600, null, 11,  2, 3, false],
    ['1553 NCB', 'Hyundai',    'Tucson',    '1.6 CRDi Klass',       2021,  47600, 'diesel',   'manual',     115, '#1e293b', 'c',   'rent_a_car',    'Sevilla', 'Sevilla',       'Rent Andalucía SA',       '954 118 220', 'flotas@rentandalucia.es',  'compra_directa', 'oferta',        'alta',  21500, 19400, 20600, 700, 24500, null, 16,  4, 0, false],
    ['7028 KFM', 'Citroën',    'C3',        'PureTech Feel',        2018,  96400, 'gasolina', 'manual',      82, '#a16207', 'b',   'milanuncios',   'Sevilla', 'Carmona',       'Enrique Vargas Moya',     '677 004 512', null,                       'compra_directa', 'liberada',      'baja',   6500,  5600,  6100, 700,  7800, null, 40, 33, 1, false],
    ['3941 JVR', 'Nissan',     'Qashqai',   '1.5 dCi Acenta',       2015, 178000, 'diesel',   'manual',     110, '#334155', 'c',   'coches_net',    'Sevilla', 'Sevilla',       'Beatriz Lorenzo Cano',    '699 145 337', 'b.lorenzo@gmail.com',      'compra_directa', 'contactada',    'media',  8900,  7200,  8100, 1400, 10500, null, 58, 41, 2, true],
    ['5602 MDL', 'Fiat',       '500',       '1.2 Lounge',           2017,  73900, 'gasolina', 'manual',      69, '#0891b2', 'c',   'facebook',      'Sevilla', 'Dos Hermanas',  'Sandra Peña Ortiz',       '622 880 141', null,                       'permuta',        'nueva',         'baja',   6200,  5400,  5900, 350,  7300, null, 63, 47, 3, true],
];

$creadas = [];
foreach ($datos as $d) {
    [$mat, $marca, $modelo, $version, $anio, $km, $comb, $cambio, $cv, $color, $etiq,
     $plat, $prov, $pobl, $prop, $tel, $email, $tipo, $estado, $prio,
     $pedido, $valoracion, $mercado, $reacond, $ventaEst, $final,
     $diasAlta, $diasContacto, $idxCom, $archivada] = $d;

    $com = $comerciales[$idxCom];
    $fila = cv_normalizar_fila([
        'matricula' => $mat, 'vin' => 'VF1' . strtoupper(substr(md5($mat), 0, 14)),
        'prop_tel1' => $tel, 'prop_tel2' => null, 'prop_nombre' => $prop, 'prop_email' => $email,
    ]);

    $sql = 'INSERT INTO cv_captaciones (
        comercial_id, comercial_nombre, asignado_en,
        plataforma, anuncio_url, fecha_deteccion, precio_anunciado,
        provincia, poblacion, direccion, codigo_postal, ubicacion_url, distancia_km,
        prop_nombre, prop_nombre_norm, prop_tel1, prop_tel1_norm, prop_tel2_norm, prop_email, prop_email_norm,
        prop_nif, prop_tipo, cliente_id, contacto_preferido, horario_contacto,
        matricula, matricula_norm, matricula_fuzzy, vin, vin_norm, marca, modelo, version, anio,
        fecha_matriculacion, km, combustible, cambio, potencia_cv, cilindrada, puertas, color, etiqueta_dgt,
        itv_vigente, itv_caducidad, tiene_cargas, cargas_importe, cargas_entidad, embargos,
        num_propietarios, impuesto_al_dia, uso_anterior, siniestros, informe_dgt,
        num_llaves, mando_adicional, manuales, rueda_repuesto, gato_herramientas, alfombrillas, chaleco_triangulos, extras,
        estado_carroceria, danos_desc, estado_pintura, estado_tapiceria, estado_neumaticos,
        correa_cambiada, correa_km, testigos, arranca_ok, obs_mecanicas,
        precio_pedido, valoracion_interna, precio_mercado, coste_reacond, precio_venta_estimado, precio_final, forma_pago,
        tipo_adquisicion, estado, prioridad, proxima_accion, proxima_accion_fecha, notas_internas,
        ultima_actividad, ultimo_contacto_at, ultimo_contacto_resultado,
        created_at, created_by, updated_at, updated_by
    ) VALUES (' . implode(',', array_fill(0, 92, '?')) . ')';

    $itvCad   = date('Y-m-d', strtotime($hoy) + rand(30, 500) * 86400);
    $conCargas = in_array($mat, ['9032 LTV', '3941 JVR'], true);

    $pdo->prepare($sql)->execute([
        $com['id'], $com['nombre'], $dias($diasAlta),
        $plat, 'https://www.' . ($plat === 'coches_net' ? 'coches.net' : ($plat === 'milanuncios' ? 'milanuncios.com' : 'wallapop.com')) . '/anuncio/' . strtolower(str_replace(' ', '', $mat)),
        $dias($diasAlta, 'Y-m-d'), $pedido + rand(200, 900),
        $prov, $pobl, 'Calle Ejemplo ' . rand(2, 90), '41' . str_pad((string)rand(1, 999), 3, '0', STR_PAD_LEFT),
        'https://maps.google.com/?q=' . rawurlencode($pobl . ', ' . $prov), rand(4, 85),
        $prop, $fila['prop_nombre_norm'], $tel, $fila['prop_tel1_norm'], '', $email, $fila['prop_email_norm'],
        null, strpos($prop, 'SL') !== false || strpos($prop, 'SA') !== false ? 'empresa' : 'particular',
        null, ['llamada', 'whatsapp', 'email'][rand(0, 2)], 'De 10:00 a 14:00',
        $mat, $fila['matricula_norm'], $fila['matricula_fuzzy'], $fila['vin'], $fila['vin_norm'],
        $marca, $modelo, $version, $anio, $anio . '-' . str_pad((string)rand(1, 12), 2, '0', STR_PAD_LEFT) . '-15',
        $km, $comb, $cambio, $cv, $cv < 100 ? 1200 : 1600, 5, $color === '#f8fafc' ? 'Blanco' : 'Gris', $etiq,
        1, $itvCad, $conCargas ? 1 : 0, $conCargas ? 4200 : null, $conCargas ? 'Banco Santander Consumer' : null, 0,
        rand(1, 3), 1, 'particular', $mat === '9032 LTV' ? 1 : 0, 0,
        rand(0, 1) ? '2' : '1', 1, 1, ['completa', 'galleta', 'kit'][rand(0, 2)], 1, 1, 1,
        'Navegador, cámara trasera, sensores de aparcamiento, llantas de aleación',
        ['excelente', 'bueno', 'bueno', 'regular'][rand(0, 3)],
        $km > 150000 ? 'Roce en paragolpes trasero y arañazos en puerta derecha.' : null,
        'original', 'bueno', $km > 120000 ? 'cambiar' : 'buenos',
        $km > 100000 ? 1 : 0, $km > 100000 ? $km - rand(10000, 30000) : null, 0, 1,
        'Mantenimiento al día en servicio oficial.',
        $pedido, $valoracion, $mercado, $reacond, $ventaEst, $final,
        $final ? 'transferencia' : null,
        $tipo, $estado, $prio,
        $estado === 'nueva' ? 'Llamar al propietario' : ($estado === 'cita' ? 'Visita para tasar el vehículo' : 'Cerrar precio'),
        date('Y-m-d', strtotime($hoy) + rand(1, 9) * 86400),
        'Captación de demostración generada para el preview.',
        $dias(max(0, $diasContacto)), $dias(max(0, $diasContacto)),
        ['contactado', 'interesado', 'pide_tiempo', 'no_contesta'][rand(0, 3)],
        $dias($diasAlta), $com['nombre'], $dias(max(0, $diasContacto)), $com['nombre'],
    ]);
    $id = (int)$pdo->lastInsertId();
    $creadas[$mat] = ['id' => $id, 'com' => $com, 'estado' => $estado, 'dias' => $diasAlta];

    // Compromiso de depósito de venta
    if ($tipo === 'deposito_venta') {
        $pdo->prepare('UPDATE cv_captaciones SET dias_comprometidos = ?, compromiso_inicio = ?, compromiso_fin = ?, importe_garantizado = ?, terminos = ? WHERE id = ?')
            ->execute([60, $dias($diasAlta, 'Y-m-d'),
                       date('Y-m-d', strtotime($dias($diasAlta, 'Y-m-d')) + 60 * 86400),
                       8500, 'Si el vehículo no se vende en 60 días, el concesionario garantiza al propietario el importe pactado.', $id]);
    }
    if ($estado === 'rechazada') {
        $pdo->prepare('UPDATE cv_captaciones SET motivo_rechazo = ? WHERE id = ?')->execute(['precio', $id]);
    }
    if ($estado === 'liberada') {
        $pdo->prepare('UPDATE cv_captaciones SET liberado_en = ? WHERE id = ?')->execute([$dias(6), $id]);
    }
    if ($archivada) {
        $pdo->prepare('UPDATE cv_captaciones SET estado = ?, estado_previo = ?, archivado_en = ?, archivado_tipo = ?, archivado_motivo = ? WHERE id = ?')
            ->execute(['archivada', $estado, $dias(max(1, $diasContacto - 30)), 'auto',
                       'Archivada automáticamente tras 30 días sin actividad.', $id]);
    }

    // Auditoría de creación
    $pdo->prepare('INSERT INTO cv_auditoria (captacion_id, tipo, campo, valor_anterior, valor_nuevo, usuario_id, usuario, created_at) VALUES (?,?,?,?,?,?,?,?)')
        ->execute([$id, 'creacion', 'Alta de la captación', null, cv_captacion_label(['marca' => $marca, 'modelo' => $modelo, 'matricula' => $mat]),
                   $com['id'], $com['nombre'], $dias($diasAlta)]);

    // Contactos
    $nContactos = max(1, min(5, (int)floor($diasAlta / 7) + 1));
    for ($i = 0; $i < $nContactos; $i++) {
        $f = $dias(max(0, $diasAlta - $i * 4));
        $pdo->prepare('INSERT INTO cv_contactos (captacion_id, fecha, usuario_id, usuario, tipo, resultado, notas, created_at) VALUES (?,?,?,?,?,?,?,?)')
            ->execute([$id, $f, $com['id'], $com['nombre'],
                       ['llamada', 'whatsapp', 'llamada', 'visita'][$i % 4],
                       $i === 0 ? 'contactado' : ['interesado', 'pide_tiempo', 'no_contesta', 'contactado'][$i % 4],
                       $i === 0 ? 'Primer contacto: el propietario confirma que sigue en venta.' : 'Seguimiento de la negociación.',
                       $f]);
    }

    // Documentación
    $items = $pdo->query('SELECT * FROM cv_doc_items ORDER BY orden')->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $cuantos = $estado === 'comprada' ? count($items) : rand(2, max(2, (int)floor(count($items) / 2)));
    foreach (array_slice($items, 0, $cuantos) as $it) {
        $pdo->prepare('INSERT INTO cv_documentos (captacion_id, item_id, item_clave, nombre, entregado, usuario, created_at, updated_at) VALUES (?,?,?,?,1,?,?,?)')
            ->execute([$id, (int)$it['id'], (string)$it['clave'], (string)$it['nombre'], $com['nombre'], $dias($diasAlta), $dias($diasAlta)]);
    }

    // Fotos
    foreach ([['exterior', 'Exterior'], ['interior', 'Interior'], ['cuentakilometros', 'Cuentakilómetros']] as $k => [$cat, $rot]) {
        if ($k > 0 && rand(0, 1) === 0) continue;
        $nombre = 'seed_' . strtolower(str_replace(' ', '', $mat)) . '_' . $cat . '.svg';
        @file_put_contents($dirFotos . '/' . $nombre, $svgCoche($mat, $color, $marca . ' ' . $modelo . ' · ' . $rot));
        $pdo->prepare('INSERT INTO cv_fotos (captacion_id, categoria, path, filename, mime, size, es_principal, orden, usuario, created_at) VALUES (?,?,?,?,?,?,?,?,?,?)')
            ->execute([$id, $cat, 'storage/fotos/' . $nombre, $nombre, 'image/svg+xml',
                       (int)@filesize($dirFotos . '/' . $nombre), $k === 0 ? 1 : 0, $k, $com['nombre'], $dias($diasAlta)]);
    }

    // Nota interna
    $pdo->prepare('INSERT INTO cv_notas (captacion_id, texto, usuario_id, usuario, created_at) VALUES (?,?,?,?,?)')
        ->execute([$id, 'El propietario prefiere que le llamemos por la tarde. Vehículo aparcado en garaje comunitario.',
                   $com['id'], $com['nombre'], $dias(max(0, $diasAlta - 1))]);
}

// ── Intentos de duplicado bloqueados (alimentan el ranking y el panel) ──────
$refs = array_values($creadas);
foreach ([[0, 'matricula', '4721-KDR', 100], [1, 'prop_tel1', '+34 655 320 114', 100], [3, 'matricula', '1120 JZB', 85]] as $k => [$i, $campo, $valor, $pct]) {
    if (!isset($refs[$i])) continue;
    $otro = $comerciales[($i + 2) % count($comerciales)];
    $pdo->prepare('INSERT INTO cv_duplicados (captacion_id, valor, campo, porcentaje, resultado, usuario_id, usuario, comercial_propietario, created_at) VALUES (?,?,?,?,?,?,?,?,?)')
        ->execute([$refs[$i]['id'], $valor, $campo, $pct, $pct >= 90 ? 'bloqueado' : 'aviso',
                   $otro['id'], $otro['nombre'], $refs[$i]['com']['nombre'], $dias(rand(1, 20))]);
    $pdo->prepare('INSERT INTO cv_auditoria (captacion_id, tipo, campo, valor_nuevo, motivo, usuario_id, usuario, created_at) VALUES (?,?,?,?,?,?,?,?)')
        ->execute([$refs[$i]['id'], 'duplicado', $campo, $valor,
                   'Intento de alta duplicada ' . ($pct >= 90 ? 'bloqueado' : 'avisado') . ' (' . $pct . '%)',
                   $otro['id'], $otro['nombre'], $dias(rand(1, 20))]);
}

// ── Solicitud de traspaso pendiente ────────────────────────────────────────
if (isset($creadas['1120 JZH'])) {
    $c = $creadas['1120 JZH'];
    $solicitante = $comerciales[2];
    $pdo->prepare('INSERT INTO cv_transferencias (captacion_id, de_usuario_id, de_usuario, solicitante_id, solicitante, motivo, estado, created_at) VALUES (?,?,?,?,?,?,?,?)')
        ->execute([$c['id'], $c['com']['id'], $c['com']['nombre'], $solicitante['id'], $solicitante['nombre'],
                   'El propietario es cliente mío de otra operación y me ha pedido tratar conmigo.', 'pendiente', $dias(2)]);
}

$pdo->prepare('INSERT OR REPLACE INTO cv_settings (clave, valor, updated_at) VALUES (?,?,?)')
    ->execute(['cv_seed_version', $cvSeedVersion, $ahora]);

error_log('[captacion_vehiculos seed] demo sembrada: ' . count($creadas) . ' captaciones');
