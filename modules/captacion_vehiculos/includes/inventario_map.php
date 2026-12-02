<?php
/**
 * CAPTACIÓN DE VEHÍCULOS · Mapa de volcado a Inventario (BUILD_SPEC §3.4).
 *
 * Fuente ÚNICA del mapeo captación → Inventario (fl_vehiculos), compartida por
 * `inventario_preflight` (pantalla de confirmación a dos columnas) y por
 * `inventario_push` (el INSERT real): así la confirmación no puede mentir sobre
 * lo que se va a volcar.
 *
 * Desde 2026-07-29 el mapeo es 1:1: `fl_vehiculos` tiene las MISMAS columnas
 * que `cv_captaciones` para la situación legal, el equipamiento y el estado
 * físico (migración `flota/db/migrate-2026-07-29-captacion.*.sql`), y los
 * desplegables comparten claves. Ya no existe el cajón de sastre que metía
 * media ficha como texto dentro de `fl_vehiculos.notas`: `notas` recibe solo
 * las notas internas de la captación.
 *
 * Requiere includes/dominio.php cargado (cv_opt_label, cv_money, cv_km, …).
 */

if (!function_exists('cv_inventario_campos')) {
    /**
     * Definición del mapeo: lista de
     * ['columna destino en fl_vehiculos', 'etiqueta visible', tipo, valor en bruto].
     * Tipos: texto | int | bool | fecha | money | km | opt:<lista de cv_opciones>.
     */
    function cv_inventario_campos(array $c): array {
        $id = (int)($c['id'] ?? 0);

        // Combustible y cambio viajan por CLAVE. Inventario replica las claves de
        // captación (fl_combustibles/fl_cambios); si una clave no existiera en el
        // destino, el campo se deja vacío en vez de escribir basura.
        $combustible = (string)($c['combustible'] ?? '');
        $cambio      = (string)($c['cambio'] ?? '');
        $combOk = function_exists('fl_combustibles')
            ? array_key_exists($combustible, fl_combustibles())
            : in_array($combustible, ['gasolina', 'diesel', 'hibrido', 'hibrido_enchufable', 'electrico', 'glp', 'gnc'], true);
        $cambOk = function_exists('fl_cambios')
            ? array_key_exists($cambio, fl_cambios())
            : in_array($cambio, ['manual', 'automatico'], true);

        $txt = function (string $col) use ($c): string { return trim((string)($c[$col] ?? '')); };
        $num = function (string $col) use ($c) {
            $v = $c[$col] ?? null;
            return ($v === null || (string)$v === '') ? '' : (int)$v;
        };
        $bool = function (string $col, int $def = 0) use ($c): int {
            $v = $c[$col] ?? null;
            return ($v === null || (string)$v === '') ? $def : ((int)$v === 1 ? 1 : 0);
        };

        $origen = 'Captación #' . $id
                . ((string)($c['plataforma'] ?? '') !== '' ? ' · ' . cv_opt_label('plataforma', (string)$c['plataforma']) : '')
                . ((string)($c['prop_nombre'] ?? '') !== '' ? ' · ' . (string)$c['prop_nombre'] : '');

        return [
            // ── Identificación ────────────────────────────────────────────────
            ['matricula',           'Matrícula',                'texto', strtoupper($txt('matricula'))],
            ['vin',                 'Bastidor (VIN)',           'texto', $txt('vin')],
            ['marca',               'Marca',                    'texto', $txt('marca')],
            ['modelo',              'Modelo',                   'texto', $txt('modelo')],
            ['version',             'Versión / acabado',        'texto', $txt('version')],
            ['anio',                'Año',                      'int',   $num('anio')],
            ['fecha_matriculacion', 'Fecha de matriculación',   'fecha', $txt('fecha_matriculacion')],
            ['km',                  'Kilómetros',               'km',    $num('km')],
            ['combustible',         'Combustible',              'opt:combustible',  $combOk ? $combustible : ''],
            ['cambio',              'Cambio',                   'opt:cambio',       $cambOk ? $cambio : ''],
            ['potencia_cv',         'Potencia (CV)',            'int',   $num('potencia_cv')],
            ['cilindrada',          'Cilindrada (cc)',          'int',   $num('cilindrada')],
            ['puertas',             'Puertas',                  'int',   $num('puertas')],
            ['color',               'Color',                    'texto', $txt('color')],
            ['etiqueta_dgt',        'Etiqueta medioambiental',  'opt:etiqueta_dgt', (string)($c['etiqueta_dgt'] ?? '')],

            // ── Situación legal y administrativa ──────────────────────────────
            ['itv_vigente',         'ITV en vigor',             'bool',  $bool('itv_vigente')],
            ['itv_caducidad',       'Caducidad de la ITV',      'fecha', $txt('itv_caducidad')],
            ['num_propietarios',    'Número de propietarios',   'int',   $num('num_propietarios')],
            ['uso_anterior',        'Uso anterior',             'opt:uso_anterior', (string)($c['uso_anterior'] ?? '')],
            ['impuesto_al_dia',     'Impuesto de circulación al día', 'bool', $bool('impuesto_al_dia')],
            ['tiene_cargas',        'Tiene cargas',             'bool',  $bool('tiene_cargas')],
            ['cargas_importe',      'Importe de las cargas',    'money', $c['cargas_importe'] ?? ''],
            ['cargas_entidad',      'Entidad de las cargas',    'texto', $txt('cargas_entidad')],
            ['embargos',            'Embargos',                 'bool',  $bool('embargos')],
            ['siniestros',          'Siniestros declarados',    'bool',  $bool('siniestros')],
            ['siniestros_desc',     'Detalle de los siniestros','texto', $txt('siniestros_desc')],

            // ── Equipamiento y llaves ─────────────────────────────────────────
            ['num_llaves',          'Llaves',                   'opt:num_llaves',     (string)($c['num_llaves'] ?? '')],
            ['mando_adicional',     'Mando adicional',          'bool',  $bool('mando_adicional')],
            ['manuales',            'Manuales',                 'bool',  $bool('manuales')],
            ['rueda_repuesto',      'Rueda de repuesto',        'opt:rueda_repuesto', (string)($c['rueda_repuesto'] ?? '')],
            ['gato_herramientas',   'Gato y herramientas',      'bool',  $bool('gato_herramientas')],
            ['alfombrillas',        'Alfombrillas',             'bool',  $bool('alfombrillas')],
            ['chaleco_triangulos',  'Chaleco y triángulos',     'bool',  $bool('chaleco_triangulos')],
            ['extras',              'Extras y equipamiento',    'texto', $txt('extras')],

            // ── Estado físico y mecánico ──────────────────────────────────────
            ['estado_carroceria',   'Estado de la carrocería',  'opt:estado_general',    (string)($c['estado_carroceria'] ?? '')],
            ['danos_desc',          'Daños visibles',           'texto', $txt('danos_desc')],
            ['estado_pintura',      'Estado de la pintura',     'opt:estado_pintura',    (string)($c['estado_pintura'] ?? '')],
            ['estado_tapiceria',    'Estado de la tapicería',   'opt:estado_general',    (string)($c['estado_tapiceria'] ?? '')],
            ['estado_neumaticos',   'Estado de los neumáticos', 'opt:estado_neumaticos', (string)($c['estado_neumaticos'] ?? '')],
            ['correa_cambiada',     'Correa de distribución cambiada', 'bool', $bool('correa_cambiada')],
            ['correa_km',           'Km del cambio de correa',  'km',    $num('correa_km')],
            ['testigos',            'Testigos encendidos',      'bool',  $bool('testigos')],
            ['testigos_desc',       'Testigos: detalle',        'texto', $txt('testigos_desc')],
            ['arranca_ok',          'Arranca y circula',        'bool',  $bool('arranca_ok', 1)],
            ['averias',             'Averías conocidas',        'texto', $txt('averias')],
            ['obs_mecanicas',       'Observaciones mecánicas',  'texto', $txt('obs_mecanicas')],

            // ── Económico, notas y trazabilidad ───────────────────────────────
            ['precio_compra',       'Precio de compra',         'money', $c['precio_final'] ?? ''],
            ['fecha_adquisicion',   'Fecha de adquisición',     'fecha', cv_today()],
            ['notas',               'Notas internas',           'texto', $txt('notas_internas')],
            ['origen_texto',        'Origen',                   'texto', $origen],
            ['captacion_id',        'Captación de origen',      'int',   $id],
        ];
    }
}

if (!function_exists('cv_inventario_mapa')) {
    /**
     * Mapa «campo de la captación → valor que se vuelca al Inventario»:
     * lista de ['clave','etiqueta','valor' (formateado es-ES),'raw','destino'].
     * `clave` y `destino` son la MISMA columna de fl_vehiculos: el mapeo es 1:1.
     */
    function cv_inventario_mapa(array $c): array {
        $out = [];
        foreach (cv_inventario_campos($c) as [$col, $etiqueta, $tipo, $raw]) {
            if (strpos($tipo, 'opt:') === 0) {
                $valor = (string)$raw === '' ? '—' : cv_opt_label(substr($tipo, 4), (string)$raw);
            } else {
                switch ($tipo) {
                    case 'int':   $valor = (string)$raw === '' ? '—' : (string)(int)$raw; break;
                    case 'km':    $valor = (string)$raw === '' || (int)$raw <= 0 ? '—' : cv_km((int)$raw); break;
                    case 'money': $valor = (string)$raw === '' ? '—' : cv_money($raw); break;
                    case 'fecha': $valor = (string)$raw === '' ? '—' : cv_date_es((string)$raw); break;
                    case 'bool':  $valor = (int)$raw === 1 ? 'Sí' : 'No'; break;
                    default:      $valor = trim((string)$raw) === '' ? '—' : (string)$raw;
                }
            }
            $out[] = ['clave' => $col, 'etiqueta' => $etiqueta, 'valor' => $valor,
                      'raw' => $raw, 'destino' => $col];
        }
        return $out;
    }
}

/* ───────────────────────────────────────────────────────────────────────────
 * Esquema REAL de fl_vehiculos: el volcado no puede dar por hecho que alguien
 * ejecutó la migración.
 *
 * En producción el install de un módulo NO se vuelve a lanzar, así que una
 * instalación antigua de `flota` puede no tener todavía las 35 columnas de
 * `flota/db/migrate-2026-07-29-captacion.*.sql`. Antes eso reventaba el
 * volcado con «Unknown column 'fecha_matriculacion' in 'INSERT INTO'». Ahora:
 *   1. se leen las columnas reales del destino,
 *   2. se intentan crear las que falten (idempotente, una a una),
 *   3. si alguna sigue sin existir (p. ej. el usuario de BD no tiene ALTER),
 *      el volcado continúa escribiendo SOLO lo que cabe y avisa de lo que no.
 * ─────────────────────────────────────────────────────────────────────────── */

if (!function_exists('cv_flota_columnas_definicion')) {
    /**
     * Columnas que este módulo puede crear en fl_vehiculos si faltan, con su
     * tipo por motor. Son EXACTAMENTE las de la migración 2026-07-29 (las
     * columnas base del inventario no se inventan: si faltan, la instalación
     * de `flota` está rota y hay que reinstalarla, no parchearla desde aquí).
     *
     * @return array<string,array{mysql:string,sqlite:string}>
     */
    function cv_flota_columnas_definicion(): array {
        $def = [
            'fecha_matriculacion' => ['DATE NULL', 'TEXT'],
            'cilindrada'          => ['INT NULL', 'INTEGER'],
            'etiqueta_dgt'        => ['VARCHAR(20) NULL', 'VARCHAR(20)'],
            'itv_vigente'         => ['TINYINT(1) NOT NULL DEFAULT 0', 'INTEGER NOT NULL DEFAULT 0'],
            'itv_caducidad'       => ['DATE NULL', 'TEXT'],
            'num_propietarios'    => ['INT NULL', 'INTEGER'],
            'uso_anterior'        => ['VARCHAR(30) NULL', 'VARCHAR(30)'],
            'tiene_cargas'        => ['TINYINT(1) NOT NULL DEFAULT 0', 'INTEGER NOT NULL DEFAULT 0'],
            'cargas_importe'      => ['DECIMAL(12,2) NULL', 'REAL'],
            'cargas_entidad'      => ['VARCHAR(190) NULL', 'VARCHAR(190)'],
            'embargos'            => ['TINYINT(1) NOT NULL DEFAULT 0', 'INTEGER NOT NULL DEFAULT 0'],
            'impuesto_al_dia'     => ['TINYINT(1) NOT NULL DEFAULT 0', 'INTEGER NOT NULL DEFAULT 0'],
            'siniestros'          => ['TINYINT(1) NOT NULL DEFAULT 0', 'INTEGER NOT NULL DEFAULT 0'],
            'siniestros_desc'     => ['TEXT NULL', 'TEXT'],
            'num_llaves'          => ['VARCHAR(10) NULL', 'VARCHAR(10)'],
            'mando_adicional'     => ['TINYINT(1) NOT NULL DEFAULT 0', 'INTEGER NOT NULL DEFAULT 0'],
            'manuales'            => ['TINYINT(1) NOT NULL DEFAULT 0', 'INTEGER NOT NULL DEFAULT 0'],
            'rueda_repuesto'      => ['VARCHAR(20) NULL', 'VARCHAR(20)'],
            'gato_herramientas'   => ['TINYINT(1) NOT NULL DEFAULT 0', 'INTEGER NOT NULL DEFAULT 0'],
            'alfombrillas'        => ['TINYINT(1) NOT NULL DEFAULT 0', 'INTEGER NOT NULL DEFAULT 0'],
            'chaleco_triangulos'  => ['TINYINT(1) NOT NULL DEFAULT 0', 'INTEGER NOT NULL DEFAULT 0'],
            'extras'              => ['TEXT NULL', 'TEXT'],
            'estado_carroceria'   => ['VARCHAR(20) NULL', 'VARCHAR(20)'],
            'danos_desc'          => ['TEXT NULL', 'TEXT'],
            'estado_pintura'      => ['VARCHAR(20) NULL', 'VARCHAR(20)'],
            'estado_tapiceria'    => ['VARCHAR(20) NULL', 'VARCHAR(20)'],
            'estado_neumaticos'   => ['VARCHAR(20) NULL', 'VARCHAR(20)'],
            'correa_cambiada'     => ['TINYINT(1) NOT NULL DEFAULT 0', 'INTEGER NOT NULL DEFAULT 0'],
            'correa_km'           => ['INT NULL', 'INTEGER'],
            'testigos'            => ['TINYINT(1) NOT NULL DEFAULT 0', 'INTEGER NOT NULL DEFAULT 0'],
            'testigos_desc'       => ['TEXT NULL', 'TEXT'],
            'arranca_ok'          => ['TINYINT(1) NOT NULL DEFAULT 1', 'INTEGER NOT NULL DEFAULT 1'],
            'averias'             => ['TEXT NULL', 'TEXT'],
            'obs_mecanicas'       => ['TEXT NULL', 'TEXT'],
            'captacion_id'        => ['INT NULL', 'INTEGER'],
        ];
        $out = [];
        foreach ($def as $col => $tipos) $out[$col] = ['mysql' => $tipos[0], 'sqlite' => $tipos[1]];
        return $out;
    }
}

if (!function_exists('cv_flota_columnas')) {
    /**
     * Columnas REALES de fl_vehiculos (col => true), en minúsculas.
     * Devuelve [] si la tabla no existe o no se puede leer el esquema: en ese
     * caso quien llama NO debe filtrar nada (mejor intentar el INSERT completo
     * y devolver el error real que escribir media ficha en silencio).
     * Caché estática por petición; `$recargar` la invalida.
     */
    function cv_flota_columnas(PDO $pdo, bool $recargar = false): array {
        static $cols = null;
        if ($cols !== null && !$recargar) return $cols;
        $cols = [];
        try {
            if (cv_is_mysql($pdo)) {
                $st = $pdo->query('SHOW COLUMNS FROM fl_vehiculos');
                foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
                    $n = strtolower(trim((string)($r['Field'] ?? '')));
                    if ($n !== '') $cols[$n] = true;
                }
            } else {
                $st = $pdo->query('PRAGMA table_info(fl_vehiculos)');
                foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
                    $n = strtolower(trim((string)($r['name'] ?? '')));
                    if ($n !== '') $cols[$n] = true;
                }
            }
        } catch (Throwable $e) {
            error_log('[captacion inventario] No se pudo leer el esquema de fl_vehiculos: ' . $e->getMessage());
            $cols = [];
        }
        return $cols;
    }
}

if (!function_exists('cv_flota_asegurar_columnas')) {
    /**
     * Se asegura de que fl_vehiculos tenga las columnas pedidas: crea con
     * ALTER TABLE las que falten y sepamos definir (cada una en su propio
     * try/catch: que una falle no aborta las demás) y devuelve el resultado.
     *
     * OJO: en MySQL un ALTER hace COMMIT implícito → llamar SIEMPRE fuera de
     * una transacción.
     *
     * @return array{columnas:array<string,true>, creadas:string[], faltantes:string[], sin_esquema:bool}
     */
    function cv_flota_asegurar_columnas(PDO $pdo, array $necesarias): array {
        $cols = cv_flota_columnas($pdo);
        if (!$cols) {
            // Sin esquema legible no se filtra nada (ver cv_flota_columnas).
            return ['columnas' => [], 'creadas' => [], 'faltantes' => [], 'sin_esquema' => true];
        }
        $motor  = cv_is_mysql($pdo) ? 'mysql' : 'sqlite';
        $defs   = cv_flota_columnas_definicion();
        $creadas = [];
        $intentado = false;
        foreach ($necesarias as $col) {
            $c = strtolower(trim((string)$col));
            if ($c === '' || isset($cols[$c]) || !isset($defs[$c])) continue;
            $intentado = true;
            try {
                $pdo->exec('ALTER TABLE fl_vehiculos ADD COLUMN ' . $c . ' ' . $defs[$c][$motor]);
                $creadas[] = $c;
                error_log('[captacion inventario] fl_vehiculos: columna «' . $c . '» creada automáticamente.');
            } catch (Throwable $e) {
                // «duplicate column name» (carrera) o falta de permiso ALTER:
                // ninguno de los dos debe abortar el resto del volcado.
                error_log('[captacion inventario] No se pudo crear fl_vehiculos.' . $c . ': ' . $e->getMessage());
            }
        }
        if ($intentado) $cols = cv_flota_columnas($pdo, true);

        $faltantes = [];
        foreach ($necesarias as $col) {
            $c = strtolower(trim((string)$col));
            if ($c !== '' && !isset($cols[$c])) $faltantes[] = $c;
        }
        return ['columnas' => $cols, 'creadas' => $creadas,
                'faltantes' => array_values(array_unique($faltantes)), 'sin_esquema' => false];
    }
}

if (!function_exists('cv_flota_etiquetas_columnas')) {
    /** Etiquetas visibles («Fecha de matriculación») de una lista de columnas. */
    function cv_flota_etiquetas_columnas(array $c, array $columnas): array {
        $etiq = [];
        foreach (cv_inventario_campos($c) as [$col, $lbl]) $etiq[strtolower($col)] = $lbl;
        $out = [];
        foreach ($columnas as $col) $out[] = $etiq[strtolower((string)$col)] ?? (string)$col;
        return $out;
    }
}

if (!function_exists('cv_flota_aviso_columnas')) {
    /** Texto único del aviso «faltan columnas en Inventario» (mismo en preflight y push). */
    function cv_flota_aviso_columnas(PDO $pdo, array $etiquetas): string {
        $n = count($etiquetas);
        if ($n === 0) return '';
        return 'El vehículo se ha creado, pero ' . $n . ' dato' . ($n === 1 ? '' : 's')
             . ' no se ' . ($n === 1 ? 'ha' : 'han') . ' podido copiar porque faltan columnas en el módulo de '
             . 'Inventario: ' . implode(', ', $etiquetas) . '. Ejecuta la migración '
             . 'flota/db/migrate-2026-07-29-captacion.' . (cv_is_mysql($pdo) ? 'mysql' : 'sqlite') . '.sql';
    }
}

if (!function_exists('cv_inventario_faltan')) {
    /** Requisitos del volcado que faltan (mismos criterios en preflight y push). */
    function cv_inventario_faltan(array $c, PDO $pdo): array {
        $id = (int)$c['id'];
        $faltan = [];
        if (trim((string)($c['matricula'] ?? '')) === '') $faltan[] = 'La matrícula';
        if (trim((string)($c['marca'] ?? '')) === '')     $faltan[] = 'La marca';
        if (trim((string)($c['modelo'] ?? '')) === '')    $faltan[] = 'El modelo';
        if ((int)($c['anio'] ?? 0) <= 0)                  $faltan[] = 'El año del vehículo';
        if ($c['km'] === null || (string)$c['km'] === '') $faltan[] = 'Los kilómetros';
        if ($c['precio_final'] === null || (string)$c['precio_final'] === '' || (float)$c['precio_final'] <= 0) {
            $faltan[] = 'El precio final acordado';
        }
        // Documentación, justificante de cargas y foto solo bloquean si el ajuste
        // «Exigir la documentación obligatoria» está activo (Configuración →
        // Ajustes → Paso a Inventario). Desactivado (por defecto desde 1.5.3) el
        // vehículo pasa a Inventario con los datos imprescindibles y el papeleo
        // se completa después. El interruptor existía en Configuración pero esta
        // función no lo leía: la casilla no hacía nada.
        if ((int)cv_setting_get('cv_inventario_exigir_docs', 0) === 1) {
            $doc = cv_doc_progreso($id);
            foreach ((array)($doc['faltan_inventario'] ?? []) as $nombre) $faltan[] = 'El documento «' . (string)$nombre . '»';
            if ((int)($c['tiene_cargas'] ?? 0) === 1) {
                $st = $pdo->prepare('SELECT COUNT(*) FROM cv_documentos WHERE captacion_id = ? AND item_clave = ? AND entregado = 1');
                $st->execute([$id, 'cancelacion_cargas']);
                if ((int)$st->fetchColumn() === 0) {
                    $faltan[] = 'La cancelación de las cargas (marca el justificante como entregado en Documentación, '
                              . 'o desmarca «Tiene cargas» si ya no aplican)';
                }
            }
            $st = $pdo->prepare('SELECT COUNT(*) FROM cv_fotos WHERE captacion_id = ?');
            $st->execute([$id]);
            if ((int)$st->fetchColumn() === 0) $faltan[] = 'Al menos una foto del vehículo';
        }
        return array_values(array_unique($faltan));
    }
}
