<?php
/**
 * pre_memoria · Extracción honesta de capítulos/partidas desde el texto de una
 * memoria de calidades. Busca palabras clave por capítulo; por cada coincidencia
 * propone una partida y consolida su precio real en vivo (go_consolidar_partida).
 * Si no reconoce nada, lo dice — no inventa. Devuelve (array → JSON) la estructura
 * para el asistente. También acepta un fichero subido (campo `memoria`).
 */

require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_presupuesto_form.crear'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$texto = (string)($_POST['texto'] ?? '');
// Soporte de subida de fichero de texto (opcional)
if ($texto === '' && !empty($_FILES['memoria']['tmp_name']) && is_uploaded_file($_FILES['memoria']['tmp_name'])) {
    $texto = (string)@file_get_contents($_FILES['memoria']['tmp_name']);
}
$texto = trim($texto);
if ($texto === '') return ['ok' => false, 'capitulos' => [], 'msg' => 'No se recibió texto de memoria.'];

// Sin depender de ext-mbstring (el sandbox solo polyfill-ea mb_substr/mb_strlen):
// strtolower ASCII + mapa de acentos/mayúsculas UTF-8 habituales en es-ES.
$hay = strtolower(strtr($texto, [
    'Á' => 'á', 'É' => 'é', 'Í' => 'í', 'Ó' => 'ó', 'Ú' => 'ú', 'Ü' => 'ü', 'Ñ' => 'ñ',
]));

/**
 * Diccionario de reconocimiento: capítulo => [keywords, [ [descripcion, unidad, cantidad, categoria_mo, horas_mo], ... ] ].
 * Las cantidades son estimaciones de arranque editables por el usuario (no se
 * disfrazan de medición real): sirven para poblar el borrador.
 */
$dic = [
    'Demoliciones' => [
        ['demol', 'derribo', 'levantad', 'retirad', 'escombro'],
        [['Demolición de tabiquería y retirada de escombros', 'm2', 30, 'peon', 0.55]],
    ],
    'Albañilería' => [
        ['tabique', 'albañil', 'ladrillo', 'yeso', 'enfoscad', 'mortero', 'alicatad', 'solad', 'gres', 'porcelán'],
        [['Tabiquería y trabajos de albañilería', 'm2', 40, 'oficial_1a', 0.75],
         ['Alicatado / solado cerámico', 'm2', 30, 'alicatador', 0.85]],
    ],
    'Fontanería' => [
        ['fontaner', 'agua', 'desagüe', 'saneamiento', 'grifer', 'ducha', 'sanitari', 'inodoro', 'lavabo', 'pex'],
        [['Renovación de red de fontanería y saneamiento', 'pa', 1, 'fontanero', 20.0]],
    ],
    'Electricidad' => [
        ['electric', 'cuadro', 'enchufe', 'mecanismo', 'iluminac', 'punto de luz', 'led'],
        [['Renovación de instalación eléctrica y puntos', 'pa', 1, 'electricista', 24.0]],
    ],
    'Carpintería' => [
        ['puerta', 'ventana', 'carpinter', 'armario', 'tarima', 'parquet', 'mueble', 'cocina'],
        [['Carpintería de madera / PVC y mobiliario', 'ud', 5, 'oficial_1a', 2.2]],
    ],
    'Climatización' => [
        ['climatiz', 'aire acondic', 'calefacc', 'aerotermia', 'radiador'],
        [['Instalación de climatización', 'pa', 1, 'electricista', 24.0]],
    ],
    'Pintura' => [
        ['pintur', 'esmalte', 'lacad', 'imprimac'],
        [['Pintura plástica en paramentos y techos', 'm2', 80, 'pintor', 0.22]],
    ],
];

$out = [];
foreach ($dic as $capNombre => [$keywords, $partidas]) {
    $match = false;
    foreach ($keywords as $kw) { if (strpos($hay, $kw) !== false) { $match = true; break; } }
    if (!$match) continue;

    $parts = [];
    foreach ($partidas as [$desc, $ud, $cant, $catMo, $horas]) {
        $partida = [
            'material_id' => null, 'codigo' => '', 'descripcion' => $desc, 'cantidad' => (float)$cant,
            'precio_material' => 0.0, 'precio_mano_obra' => 0.0, 'precio_indirecto' => 0.0,
            'categoria_mo' => $catMo, 'horas_mo' => (float)$horas, 'fuente_precio' => 'manual',
        ];
        $c = go_consolidar_partida($pdo, $partida);
        $parts[] = [
            'codigo' => '', 'descripcion' => $desc, 'unidad' => $ud, 'cantidad' => (float)$cant,
            'precio_material' => round((float)$c['precio_material'], 2),
            'precio_mano_obra' => round((float)$c['precio_mano_obra'], 2),
            'precio_indirecto' => 0.0, 'horas_mo' => (float)$horas, 'categoria_mo' => $catMo,
            'fuente_precio' => (string)$c['fuente_precio'],
        ];
    }
    $out[] = ['codigo' => '', 'nombre' => $capNombre, 'partidas' => $parts];
}

if (!$out) {
    return ['ok' => true, 'capitulos' => [], 'msg' => 'No se reconocieron capítulos en el texto. Añádelos manualmente en el paso 3.'];
}

return ['ok' => true, 'capitulos' => $out, 'msg' => count($out) . ' capítulo(s) detectados a partir de la memoria. Revísalos y ajústalos.'];
