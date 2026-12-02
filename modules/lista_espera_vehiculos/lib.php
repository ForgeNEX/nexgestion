<?php
/**
 * Lista de espera de vehículos · capa de datos y vocabulario.
 *
 * REGLA: la vista compone; `lib.php` lee, escribe y normaliza. Todo con el
 * prefijo del módulo (`lev_`) porque el core carga este fichero en el MISMO
 * espacio global que el resto de módulos.
 *
 * Este módulo NO modifica a otros. Se relaciona con dos superficies del CRM:
 *  - Clientes del core (tabla `clients`): «Pasar a cliente» crea/enlaza el
 *    contacto leyendo el esquema REAL de la tabla (patrón de captación).
 *  - Taller de reparaciones (`taller_reparaciones`): «Pasar a taller» postea a
 *    su acción canónica `router.php?view=tr_recepcion&action=save_order`.
 */

declare(strict_types=1);

/* ───────────────────────── Vocabulario (listas blancas) ──────────────────── */

/** Tipos de vehículo admitidos. @return array<string,string> */
function lev_tipos_vehiculo(): array
{
    return [
        'coche' => 'Coche',
        'moto' => 'Moto',
        'bicicleta' => 'Bicicleta',
        'furgoneta' => 'Furgoneta',
        'patinete' => 'Patinete / VMP',
        'otro' => 'Otro',
    ];
}

/** Iconos de tipo de vehículo (nombres del set data-core-icon). @return array<string,string> */
function lev_tipos_vehiculo_iconos(): array
{
    return [
        'coche' => 'car',
        'moto' => 'bike',
        'bicicleta' => 'bike',
        'furgoneta' => 'truck',
        'patinete' => 'zap',
        'otro' => 'help-circle',
    ];
}

/** Tipos de vehículo que normalmente NO llevan matrícula. @return list<string> */
function lev_tipos_sin_matricula(): array
{
    return ['bicicleta', 'patinete', 'otro'];
}

/** Prioridades del módulo (las que pidió el negocio: alta / neutra / baja). */
function lev_prioridades(): array
{
    return [
        'alta' => 'Alta',
        'neutra' => 'Neutra',
        'baja' => 'Baja',
    ];
}

/** Tono semántico de cada prioridad (la primitiva lo traduce a color). */
function lev_prioridad_tonos(): array
{
    return [
        'alta' => 'warning',   // triángulo naranja
        'neutra' => 'neutral', // gris
        'baja' => 'info',      // azul
    ];
}

/** Prioridad del módulo → prioridad del Taller (`tr_priority_options`). */
function lev_prioridad_taller(string $prioridad): string
{
    return [
        'alta' => 'alta',
        'neutra' => 'media',
        'baja' => 'baja',
    ][$prioridad] ?? 'media';
}

/** Estados de seguimiento dentro de la lista de espera. */
function lev_estados(): array
{
    return [
        'nuevo' => 'Nuevo',
        'contactado' => 'Contactado',
        'presupuestado' => 'Presupuestado',
        'citado' => 'Citado',
        'listo' => 'Listo para entrar',
        'en_taller' => 'En taller',
        'descartado' => 'Descartado',
    ];
}

/** Tono semántico de cada estado. */
function lev_estado_tonos(): array
{
    return [
        'nuevo' => 'neutral',
        'contactado' => 'info',
        'presupuestado' => 'special',
        'citado' => 'warning',
        'listo' => 'success',
        'en_taller' => 'success',
        'descartado' => 'danger',
    ];
}

/** Origen del contacto. */
function lev_origenes(): array
{
    return [
        'mostrador' => 'Mostrador',
        'llamada' => 'Llamada',
        'web' => 'Web',
        'whatsapp' => 'WhatsApp',
        'recomendacion' => 'Recomendación',
        'otro' => 'Otro',
    ];
}

/** Navegación entre superficies del módulo (barra de sección). */
function lev_navegacion(): array
{
    return [
        ['view' => 'lev_lista', 'label' => 'Lista de espera'],
        ['view' => 'lev_ajustes', 'label' => 'Ajustes'],
    ];
}

/** Ordenaciones admitidas: clave => [label, sql]. */
function lev_ordenes(): array
{
    return [
        'prioridad_desc' => ['label' => 'Prioridad y plazo', 'sql' => "CASE prioridad WHEN 'alta' THEN 0 WHEN 'neutra' THEN 1 ELSE 2 END ASC, (plazo_fecha IS NULL) ASC, plazo_fecha ASC, created_at DESC"],
        'plazo_asc' => ['label' => 'Plazo más próximo', 'sql' => '(plazo_fecha IS NULL) ASC, plazo_fecha ASC, created_at DESC'],
        'reciente_desc' => ['label' => 'Más recientes', 'sql' => 'created_at DESC'],
        'antiguo_asc' => ['label' => 'Más antiguos', 'sql' => 'created_at ASC'],
    ];
}

/** Etiquetas de las ordenaciones, en la forma que espera `ListSort`. */
function lev_orden_opciones(): array
{
    $opciones = [];
    foreach (lev_ordenes() as $clave => $definicion) {
        $opciones[$clave] = (string) $definicion['label'];
    }

    return $opciones;
}

/** Tamaños de página admitidos por el listado. */
function lev_tamanos_pagina(): array
{
    return [10, 25, 50];
}

/** Normaliza el tamaño de página pedido por la URL (evita que `?per_page=999` tumbe CoreList). */
function lev_tamano_pagina(string $parametro): int
{
    $permitidos = lev_tamanos_pagina();
    $pedido = (int) ($_GET[$parametro] ?? 0);

    return in_array($pedido, $permitidos, true) ? $pedido : $permitidos[0];
}

/* ───────────────────────────── Utilidades ────────────────────────────────── */

/** Marca de tiempo actual en formato del CRM. */
function lev_now(): string
{
    return date('Y-m-d H:i:s');
}

/** Teléfono normalizado (solo dígitos, sin prefijo local) para deduplicar. */
function lev_norm_tel(string $tel): string
{
    $solo = preg_replace('/\D+/', '', $tel) ?? '';
    // Quita prefijo internacional español para comparar 600123123 == +34600123123.
    if (strlen($solo) > 9 && str_starts_with($solo, '34')) {
        $solo = substr($solo, 2);
    }

    return $solo;
}

/** Email normalizado (minúsculas, recortado) para deduplicar. */
function lev_norm_email(string $email): string
{
    $email = trim($email);

    return $email === '' ? '' : mb_strtolower($email, 'UTF-8');
}

/**
 * Estado del semáforo del plazo.
 *
 * - verde (`success`) si faltan MÁS de 1 día.
 * - rojo  (`danger`)  si falta 1 día o menos (el día antes) o ya venció.
 *
 * @return array{tiene:bool, tono:string, label:string, dias:?int, vencido:bool}
 */
function lev_plazo_estado(?string $plazoFecha): array
{
    $plazoFecha = trim((string) $plazoFecha);
    if ($plazoFecha === '') {
        return ['tiene' => false, 'tono' => 'neutral', 'label' => 'Sin plazo', 'dias' => null, 'vencido' => false];
    }
    try {
        $hoy = new DateTimeImmutable('today');
        $plazo = new DateTimeImmutable(substr($plazoFecha, 0, 10));
    } catch (Throwable $e) {
        return ['tiene' => false, 'tono' => 'neutral', 'label' => 'Sin plazo', 'dias' => null, 'vencido' => false];
    }
    $dias = (int) $hoy->diff($plazo)->format('%r%a');
    $etiquetaFecha = $plazo->format('d/m/Y');

    if ($dias < 0) {
        return ['tiene' => true, 'tono' => 'danger', 'label' => 'Vencido · ' . $etiquetaFecha, 'dias' => $dias, 'vencido' => true];
    }
    if ($dias <= 1) {
        $txt = $dias === 0 ? 'Vence hoy' : 'Vence mañana';

        return ['tiene' => true, 'tono' => 'danger', 'label' => $txt . ' · ' . $etiquetaFecha, 'dias' => $dias, 'vencido' => false];
    }

    return ['tiene' => true, 'tono' => 'success', 'label' => 'En plazo · ' . $etiquetaFecha, 'dias' => $dias, 'vencido' => false];
}

/* ─────────────────────────── Consultas del listado ───────────────────────── */

/**
 * Página del listado, ya filtrada, ordenada y contada. Todo el filtrado ocurre
 * en SQL con sentencias preparadas; el orden se resuelve contra `lev_ordenes()`.
 *
 * @return array{rows: list<array<string,mixed>>, total: int, page: int}
 */
function lev_listar_entradas(
    PDO $pdo,
    string $busqueda,
    string $tipo,
    string $prioridad,
    string $estado,
    string $orden,
    int $pagina,
    int $porPagina
): array {
    $ordenes = lev_ordenes();
    $ordenSql = (string) ($ordenes[$orden]['sql'] ?? $ordenes['prioridad_desc']['sql']);

    $where = ['deleted_at IS NULL'];
    $parametros = [];

    if ($busqueda !== '') {
        $where[] = '(cli_nombre LIKE :q OR cli_apellidos LIKE :q OR cli_telefono LIKE :q OR veh_matricula LIKE :q OR veh_marca LIKE :q OR veh_modelo LIKE :q)';
        $parametros[':q'] = '%' . $busqueda . '%';
    }
    if (array_key_exists($tipo, lev_tipos_vehiculo())) {
        $where[] = 'veh_tipo = :tipo';
        $parametros[':tipo'] = $tipo;
    }
    if (array_key_exists($prioridad, lev_prioridades())) {
        $where[] = 'prioridad = :prioridad';
        $parametros[':prioridad'] = $prioridad;
    }
    if (array_key_exists($estado, lev_estados())) {
        $where[] = 'estado = :estado';
        $parametros[':estado'] = $estado;
    }
    $condiciones = implode(' AND ', $where);

    $conteo = $pdo->prepare("SELECT COUNT(*) FROM lev_entradas WHERE {$condiciones}");
    $conteo->execute($parametros);
    $total = (int) $conteo->fetchColumn();

    $porPagina = max(1, $porPagina);
    $ultimaPagina = max(1, (int) ceil($total / $porPagina));
    $pagina = min(max(1, $pagina), $ultimaPagina);
    $desplazamiento = ($pagina - 1) * $porPagina;

    $consulta = $pdo->prepare(
        "SELECT * FROM lev_entradas
          WHERE {$condiciones}
       ORDER BY {$ordenSql}
          LIMIT {$porPagina} OFFSET {$desplazamiento}"
    );
    $consulta->execute($parametros);
    $filas = $consulta->fetchAll(PDO::FETCH_ASSOC) ?: [];

    return ['rows' => lev_preparar_filas($filas), 'total' => $total, 'page' => $pagina];
}

/**
 * Añade a cada fila los campos YA FORMATEADOS que pinta el listado (labels,
 * tonos, semáforo del plazo, identificador de vehículo). Solo datos, sin piel.
 *
 * @param list<array<string,mixed>> $filas
 * @return list<array<string,mixed>>
 */
function lev_preparar_filas(array $filas): array
{
    $tipos = lev_tipos_vehiculo();
    $iconos = lev_tipos_vehiculo_iconos();
    $prioridades = lev_prioridades();
    $prioridadTonos = lev_prioridad_tonos();
    $estados = lev_estados();
    $estadoTonos = lev_estado_tonos();

    return array_map(static function (array $fila) use ($tipos, $iconos, $prioridades, $prioridadTonos, $estados, $estadoTonos): array {
        $tipo = (string) ($fila['veh_tipo'] ?? 'coche');
        $prioridad = (string) ($fila['prioridad'] ?? 'neutra');
        $estado = (string) ($fila['estado'] ?? 'nuevo');

        $fila['tipo_label'] = $tipos[$tipo] ?? $tipo;
        $fila['tipo_icono'] = $iconos[$tipo] ?? 'help-circle';
        $fila['prioridad_label'] = $prioridades[$prioridad] ?? $prioridad;
        $fila['prioridad_tono'] = $prioridadTonos[$prioridad] ?? 'neutral';
        $fila['estado_label'] = $estados[$estado] ?? $estado;
        $fila['estado_tono'] = $estadoTonos[$estado] ?? 'neutral';

        $plazo = lev_plazo_estado((string) ($fila['plazo_fecha'] ?? ''));
        $fila['plazo_tono'] = $plazo['tono'];
        $fila['plazo_label'] = $plazo['label'];

        $ident = trim((string) ($fila['veh_matricula'] ?? ''));
        if ($ident === '') {
            $ident = trim((string) ($fila['veh_vin'] ?? ''));
        }
        if ($ident === '') {
            $ident = 'Sin matrícula';
        }
        $fila['veh_ident'] = $ident;
        $marcaModelo = trim(((string) ($fila['veh_marca'] ?? '')) . ' ' . ((string) ($fila['veh_modelo'] ?? '')));
        $fila['veh_desc'] = $marcaModelo !== '' ? $marcaModelo : ($tipos[$tipo] ?? $tipo);

        $nombre = trim(((string) ($fila['cli_nombre'] ?? '')) . ' ' . ((string) ($fila['cli_apellidos'] ?? '')));
        $fila['cli_label'] = $nombre !== '' ? $nombre : 'Sin nombre';
        $fila['cliente_creado'] = (int) ($fila['cliente_id'] ?? 0) > 0;
        $fila['en_taller'] = trim((string) ($fila['taller_enviado_at'] ?? '')) !== '';

        return $fila;
    }, $filas);
}

/** Cuenta de entradas activas por estado (para el widget de dashboard). */
function lev_contar_por_estado(PDO $pdo): array
{
    $out = [];
    try {
        $stmt = $pdo->query('SELECT estado, COUNT(*) AS n FROM lev_entradas WHERE deleted_at IS NULL GROUP BY estado');
        foreach ($stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [] as $fila) {
            $out[(string) ($fila['estado'] ?? '')] = (int) ($fila['n'] ?? 0);
        }
    } catch (Throwable $e) {
        $out = [];
    }

    return $out;
}

/**
 * Usuarios del CRM para el desplegable «asignado a» (id => nombre visible).
 * Lee la tabla `users` del core de forma tolerante al esquema; si no existe o
 * falla, devuelve vacío y el formulario simplemente no ofrece asignación.
 *
 * @return array<int,string>
 */
function lev_listar_usuarios(PDO $pdo): array
{
    $out = [];
    foreach (['name', 'nombre', 'full_name', 'username', 'email'] as $colNombre) {
        try {
            $stmt = $pdo->query("SELECT id, {$colNombre} AS etiqueta FROM users ORDER BY {$colNombre} ASC");
            foreach ($stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [] as $fila) {
                $id = (int) ($fila['id'] ?? 0);
                if ($id > 0) {
                    $out[$id] = trim((string) ($fila['etiqueta'] ?? '')) !== '' ? trim((string) $fila['etiqueta']) : ('Usuario #' . $id);
                }
            }
            if ($out !== []) {
                return $out;
            }
        } catch (Throwable $e) {
            // Prueba con la siguiente columna candidata.
        }
    }

    return $out;
}

/** Una entrada por id (no borrada), o `null`. */
function lev_obtener_entrada(PDO $pdo, int $id): ?array
{
    if ($id <= 0) {
        return null;
    }
    $consulta = $pdo->prepare('SELECT * FROM lev_entradas WHERE id = :id AND deleted_at IS NULL LIMIT 1');
    $consulta->execute([':id' => $id]);
    $fila = $consulta->fetch(PDO::FETCH_ASSOC);

    return is_array($fila) ? $fila : null;
}

/**
 * Normaliza y valida la entrada del formulario. La comparten alta y edición.
 *
 * @param array<string,mixed> $entrada
 * @return array{ok:bool, error:string, data:array<string,mixed>}
 */
function lev_validar_entrada(array $entrada): array
{
    $nombre = trim((string) ($entrada['cli_nombre'] ?? ''));
    $apellidos = trim((string) ($entrada['cli_apellidos'] ?? ''));
    $telefono = trim((string) ($entrada['cli_telefono'] ?? ''));
    $email = trim((string) ($entrada['cli_email'] ?? ''));
    $nif = trim((string) ($entrada['cli_nif'] ?? ''));
    $direccion = trim((string) ($entrada['cli_direccion'] ?? ''));

    $tipo = strtolower(trim((string) ($entrada['veh_tipo'] ?? 'coche')));
    $matricula = strtoupper(trim((string) ($entrada['veh_matricula'] ?? '')));
    $marca = trim((string) ($entrada['veh_marca'] ?? ''));
    $modelo = trim((string) ($entrada['veh_modelo'] ?? ''));
    $anio = (int) ($entrada['veh_anio'] ?? 0);
    $vin = strtoupper(trim((string) ($entrada['veh_vin'] ?? '')));
    $color = trim((string) ($entrada['veh_color'] ?? ''));
    $km = (int) ($entrada['veh_km'] ?? 0);

    $motivo = trim((string) ($entrada['motivo'] ?? ''));
    $notas = trim((string) ($entrada['notas'] ?? ''));

    $plazo = trim((string) ($entrada['plazo_fecha'] ?? ''));
    $prioridad = strtolower(trim((string) ($entrada['prioridad'] ?? 'neutra')));
    $estado = strtolower(trim((string) ($entrada['estado'] ?? 'nuevo')));
    $origen = strtolower(trim((string) ($entrada['origen'] ?? 'mostrador')));
    $asignado = (int) ($entrada['asignado_user_id'] ?? 0);
    $cita = trim((string) ($entrada['cita_fecha'] ?? ''));
    $presupuesto = str_replace(',', '.', trim((string) ($entrada['presupuesto_estimado'] ?? '')));

    if ($nombre === '' || mb_strlen($nombre) > 120) {
        return ['ok' => false, 'error' => 'El nombre del posible cliente es obligatorio (máx. 120 caracteres).', 'data' => []];
    }
    if ($telefono === '' || mb_strlen($telefono) > 40) {
        return ['ok' => false, 'error' => 'El teléfono del posible cliente es obligatorio.', 'data' => []];
    }
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'error' => 'El email no tiene un formato válido.', 'data' => []];
    }
    if (!array_key_exists($tipo, lev_tipos_vehiculo())) {
        return ['ok' => false, 'error' => 'El tipo de vehículo no pertenece al catálogo del módulo.', 'data' => []];
    }
    // La matrícula es obligatoria solo para vehículos que suelen llevarla.
    if ($matricula === '' && !in_array($tipo, lev_tipos_sin_matricula(), true)) {
        return ['ok' => false, 'error' => 'La matrícula es obligatoria para este tipo de vehículo (para motos/bicis puedes dejarla vacía).', 'data' => []];
    }
    if ($matricula !== '' && !preg_match('/^[A-Z0-9 \-]{2,20}$/', $matricula)) {
        return ['ok' => false, 'error' => 'La matrícula admite de 2 a 20 caracteres (letras, dígitos, espacio y guion).', 'data' => []];
    }
    if ($anio !== 0 && ($anio < 1900 || $anio > (int) date('Y') + 1)) {
        return ['ok' => false, 'error' => 'El año del vehículo no es válido.', 'data' => []];
    }
    if ($motivo === '') {
        return ['ok' => false, 'error' => 'El motivo o avería a revisar es obligatorio.', 'data' => []];
    }
    if (!array_key_exists($prioridad, lev_prioridades())) {
        $prioridad = 'neutra';
    }
    if (!array_key_exists($estado, lev_estados())) {
        $estado = 'nuevo';
    }
    if (!array_key_exists($origen, lev_origenes())) {
        $origen = 'mostrador';
    }
    if ($plazo !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $plazo)) {
        return ['ok' => false, 'error' => 'El plazo debe tener formato de fecha (AAAA-MM-DD).', 'data' => []];
    }
    $citaSql = null;
    if ($cita !== '') {
        $ts = strtotime(str_replace('T', ' ', $cita));
        if ($ts === false) {
            return ['ok' => false, 'error' => 'La fecha de cita no es válida.', 'data' => []];
        }
        $citaSql = date('Y-m-d H:i:s', $ts);
    }
    $presupuestoVal = $presupuesto === '' ? null : (float) $presupuesto;
    if ($presupuestoVal !== null && ($presupuestoVal < 0 || $presupuestoVal > 9999999)) {
        return ['ok' => false, 'error' => 'El presupuesto estimado no es válido.', 'data' => []];
    }

    return [
        'ok' => true,
        'error' => '',
        'data' => [
            'cli_nombre' => $nombre,
            'cli_apellidos' => $apellidos !== '' ? $apellidos : null,
            'cli_telefono' => $telefono,
            'cli_email' => $email !== '' ? $email : null,
            'cli_nif' => $nif !== '' ? $nif : null,
            'cli_direccion' => $direccion !== '' ? $direccion : null,
            'cli_tel_norm' => lev_norm_tel($telefono),
            'cli_email_norm' => lev_norm_email($email),
            'veh_tipo' => $tipo,
            'veh_matricula' => $matricula !== '' ? $matricula : null,
            'veh_marca' => $marca !== '' ? $marca : null,
            'veh_modelo' => $modelo !== '' ? $modelo : null,
            'veh_anio' => $anio > 0 ? $anio : null,
            'veh_vin' => $vin !== '' ? $vin : null,
            'veh_color' => $color !== '' ? $color : null,
            'veh_km' => $km > 0 ? $km : null,
            'motivo' => $motivo,
            'notas' => $notas !== '' ? $notas : null,
            'plazo_fecha' => $plazo !== '' ? $plazo : null,
            'prioridad' => $prioridad,
            'estado' => $estado,
            'origen' => $origen,
            'asignado_user_id' => $asignado > 0 ? $asignado : null,
            'cita_fecha' => $citaSql,
            'presupuesto_estimado' => $presupuestoVal,
        ],
    ];
}

/**
 * Matrícula que se enviará al Taller. El Taller exige matrícula para crear el
 * vehículo; para motos/bicis sin matrícula se genera un código sustituto estable
 * a partir del VIN o del id de la entrada. (Decisión de producto.)
 */
function lev_matricula_para_taller(array $entrada): string
{
    $mat = strtoupper(trim((string) ($entrada['veh_matricula'] ?? '')));
    if ($mat !== '') {
        return $mat;
    }
    $vin = strtoupper(trim((string) ($entrada['veh_vin'] ?? '')));
    if ($vin !== '') {
        return substr($vin, 0, 20);
    }

    return 'SINMAT-' . str_pad((string) ((int) ($entrada['id'] ?? 0)), 5, '0', STR_PAD_LEFT);
}

/** Apellido de verificación para el Taller (obligatorio en su recepción). */
function lev_apellido_verificacion(array $entrada): string
{
    $ap = trim((string) ($entrada['cli_apellidos'] ?? ''));
    if ($ap !== '') {
        return $ap;
    }
    $nombre = trim((string) ($entrada['cli_nombre'] ?? ''));
    $tokens = preg_split('/\s+/u', $nombre) ?: [];

    return count($tokens) > 1 ? (string) end($tokens) : ($nombre !== '' ? $nombre : 'cliente');
}

/* ─────────────────────────────── Ajustes ─────────────────────────────────── */

function lev_ajustes_por_defecto(): array
{
    return [
        'titulo_listado' => 'Lista de espera de vehículos',
        'prioridad_por_defecto' => 'neutra',
        'origen_por_defecto' => 'mostrador',
        'plazo_dias_defecto' => '7',
    ];
}

/** @return array<string,string> */
function lev_leer_ajustes(PDO $pdo): array
{
    $valores = lev_ajustes_por_defecto();
    try {
        $consulta = $pdo->query('SELECT clave, valor FROM lev_ajustes');
        foreach ($consulta !== false ? $consulta->fetchAll(PDO::FETCH_ASSOC) : [] as $fila) {
            $clave = (string) ($fila['clave'] ?? '');
            if (array_key_exists($clave, $valores)) {
                $valores[$clave] = (string) ($fila['valor'] ?? '');
            }
        }
    } catch (Throwable $e) {
        // Se devuelven los valores por defecto.
    }

    return $valores;
}

/** @param array<string,mixed> $entrada */
function lev_guardar_ajustes(PDO $pdo, array $entrada): void
{
    $conocidos = lev_ajustes_por_defecto();
    if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
        $sentencia = $pdo->prepare(
            'INSERT INTO lev_ajustes (clave, valor) VALUES (:clave, :valor)
             ON CONFLICT(clave) DO UPDATE SET valor = excluded.valor'
        );
    } else {
        $sentencia = $pdo->prepare(
            'INSERT INTO lev_ajustes (clave, valor) VALUES (:clave, :valor)
             ON DUPLICATE KEY UPDATE valor = VALUES(valor)'
        );
    }
    foreach (array_keys($conocidos) as $clave) {
        if (!array_key_exists($clave, $entrada)) {
            continue;
        }
        $sentencia->execute([':clave' => $clave, ':valor' => (string) $entrada[$clave]]);
    }
}

/* ────────────────────────────── Adjuntos ─────────────────────────────────── */

/** Lista de adjuntos de una entrada. @return list<array<string,mixed>> */
function lev_listar_adjuntos(PDO $pdo, int $entradaId): array
{
    if ($entradaId <= 0) {
        return [];
    }
    try {
        $stmt = $pdo->prepare('SELECT * FROM lev_adjuntos WHERE entrada_id = :id ORDER BY id DESC');
        $stmt->execute([':id' => $entradaId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        return [];
    }
}

/* ──────────────── Clientes del core: creación adaptada al esquema ─────────── */
/*
 * Igual que hace `captacion_vehiculos`: el esquema de `clients` cambia entre
 * instalaciones del core, así que se lee el esquema REAL y se rellenan nombre,
 * apellidos, teléfono, email, NIF, dirección, propiedad, estado, etapa
 * (lifecycle_stage = 'cliente' para que el Taller lo vea), borrado lógico,
 * fechas y cualquier columna NOT NULL sin defecto. Autocontenido (prefijo
 * `lev_`): no depende de que captación esté instalado.
 */

/** Forma normalizada de un nombre de columna: minúsculas, sin separadores. */
function lev_col_norm(string $c): string
{
    return preg_replace('/[^a-z0-9]/', '', strtolower($c)) ?? strtolower($c);
}

/** Clasifica el tipo SQL en una familia lógica. */
function lev_col_kind(string $tipo): string
{
    $t = strtolower($tipo);
    if (str_contains($t, 'int')) {
        return str_contains($t, 'tinyint(1)') ? 'bool' : 'int';
    }
    if (str_contains($t, 'bool')) {
        return 'bool';
    }
    if (str_contains($t, 'dec') || str_contains($t, 'float') || str_contains($t, 'double') || str_contains($t, 'real') || str_contains($t, 'numeric')) {
        return 'float';
    }
    if (str_contains($t, 'datetime') || str_contains($t, 'timestamp')) {
        return 'datetime';
    }
    if (str_contains($t, 'date')) {
        return 'date';
    }
    if (str_contains($t, 'time')) {
        return 'time';
    }
    if (str_contains($t, 'enum')) {
        return 'enum';
    }

    return 'text';
}

/**
 * Esquema real de la tabla `clients`.
 *
 * @return array<string,array{tipo:string,notnull:bool,default:?string,pk:bool,auto:bool,enum:list<string>}>
 */
function lev_clients_schema(PDO $pdo): array
{
    $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
    $schema = [];
    try {
        if ($driver === 'sqlite') {
            $rows = $pdo->query('PRAGMA table_info(clients)');
            foreach ($rows ? $rows->fetchAll(PDO::FETCH_ASSOC) : [] as $r) {
                $name = (string) ($r['name'] ?? '');
                if ($name === '') {
                    continue;
                }
                $schema[$name] = [
                    'tipo' => (string) ($r['type'] ?? ''),
                    'notnull' => (int) ($r['notnull'] ?? 0) === 1,
                    'default' => $r['dflt_value'] !== null ? (string) $r['dflt_value'] : null,
                    'pk' => (int) ($r['pk'] ?? 0) === 1,
                    'auto' => (int) ($r['pk'] ?? 0) === 1,
                    'enum' => [],
                ];
            }
        } else {
            $stmt = $pdo->query('SHOW COLUMNS FROM clients');
            foreach ($stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [] as $r) {
                $name = (string) ($r['Field'] ?? '');
                if ($name === '') {
                    continue;
                }
                $tipo = (string) ($r['Type'] ?? '');
                $enum = [];
                if (preg_match('/^enum\((.*)\)$/i', $tipo, $mm)) {
                    foreach (explode(',', $mm[1]) as $opt) {
                        $enum[] = trim($opt, " '\"");
                    }
                }
                $schema[$name] = [
                    'tipo' => $tipo,
                    'notnull' => strtoupper((string) ($r['Null'] ?? 'YES')) === 'NO',
                    'default' => $r['Default'] !== null ? (string) $r['Default'] : null,
                    'pk' => strtoupper((string) ($r['Key'] ?? '')) === 'PRI',
                    'auto' => str_contains(strtolower((string) ($r['Extra'] ?? '')), 'auto_increment'),
                    'enum' => $enum,
                ];
            }
        }
    } catch (Throwable $e) {
        $schema = [];
    }

    return $schema;
}

/** Primera columna existente de una lista de candidatas (emparejamiento normalizado). */
function lev_clients_col(array $schema, array $candidatas): ?string
{
    $idx = [];
    foreach (array_keys($schema) as $realCol) {
        $idx[lev_col_norm($realCol)] = $realCol;
    }
    foreach ($candidatas as $cand) {
        $c = $idx[lev_col_norm((string) $cand)] ?? null;
        if ($c !== null) {
            return $c;
        }
    }

    return null;
}

/** Todas las columnas de teléfono de `clients`, en orden de preferencia. */
function lev_clients_cols_tel(array $schema): array
{
    $idx = [];
    foreach (array_keys($schema) as $realCol) {
        $idx[lev_col_norm($realCol)] = $realCol;
    }
    $out = [];
    foreach (['phone', 'telefono', 'tel', 'mobile', 'movil', 'phone1', 'telefono1', 'phone2', 'telefono2', 'tel2', 'movil2', 'whatsapp'] as $cand) {
        $c = $idx[lev_col_norm($cand)] ?? null;
        if ($c !== null && !in_array($c, $out, true)) {
            $out[] = $c;
        }
    }

    return $out;
}

/** Parte un nombre completo español en [nombre, primer apellido, segundo apellido]. */
function lev_nombre_partir(string $completo): array
{
    $completo = trim(preg_replace('/\s+/u', ' ', $completo) ?? '');
    if ($completo === '') {
        return ['', '', ''];
    }
    $tokens = preg_split('/\s+/u', $completo) ?: [];
    if (count($tokens) <= 1) {
        return [$completo, '', ''];
    }
    $particulas = ['de', 'del', 'la', 'las', 'los', 'el', 'da', 'do', 'van', 'von', 'di', 'du', 'le', 'san', 'santa', 'y'];
    $nombre = (string) array_shift($tokens);
    $ap1 = [];
    $ap2 = [];
    $cerrado = false;
    foreach ($tokens as $t) {
        if (!$cerrado) {
            $ap1[] = $t;
            if (!in_array(mb_strtolower($t, 'UTF-8'), $particulas, true)) {
                $cerrado = true;
            }
            continue;
        }
        $ap2[] = $t;
    }

    return [$nombre, implode(' ', $ap1), implode(' ', $ap2)];
}

/** Busca un cliente existente por teléfono o email. @return array{id:int,fila:array}|null */
function lev_cliente_existente(PDO $pdo, array $schema, string $telefono, string $email): ?array
{
    // Por teléfono (comparando la parte final, más robusto ante prefijos).
    $telNorm = lev_norm_tel($telefono);
    if ($telNorm !== '' && strlen($telNorm) >= 6) {
        foreach (lev_clients_cols_tel($schema) as $col) {
            try {
                $stmt = $pdo->prepare("SELECT * FROM clients WHERE {$col} LIKE ? LIMIT 1");
                $stmt->execute(['%' . substr($telNorm, -9)]);
                $fila = $stmt->fetch(PDO::FETCH_ASSOC);
                if (is_array($fila) && (int) ($fila['id'] ?? 0) > 0) {
                    return ['id' => (int) $fila['id'], 'fila' => $fila];
                }
            } catch (Throwable $e) {
                // siguiente columna
            }
        }
    }
    // Por email exacto.
    $emailNorm = lev_norm_email($email);
    if ($emailNorm !== '') {
        $colEmail = lev_clients_col($schema, ['email', 'correo', 'mail', 'email1', 'correo_electronico']);
        if ($colEmail !== null) {
            try {
                $stmt = $pdo->prepare("SELECT * FROM clients WHERE LOWER({$colEmail}) = ? LIMIT 1");
                $stmt->execute([$emailNorm]);
                $fila = $stmt->fetch(PDO::FETCH_ASSOC);
                if (is_array($fila) && (int) ($fila['id'] ?? 0) > 0) {
                    return ['id' => (int) $fila['id'], 'fila' => $fila];
                }
            } catch (Throwable $e) {
                // sin coincidencia
            }
        }
    }

    return null;
}

/**
 * Construye la fila a insertar en `clients` para el esquema recibido. Función
 * pura (no toca la BD).
 *
 * @return array{datos:array<string,mixed>, motivos:array<string,string>}
 */
function lev_clients_fila_construir(array $schema, array $v, array $ctx = []): array
{
    $ahora = (string) ($ctx['ahora'] ?? lev_now());
    $hoy = substr($ahora, 0, 10);
    $uid = (int) ($ctx['user_id'] ?? 0);
    $uname = trim((string) ($ctx['user_name'] ?? ''));
    $tipo = (string) ($ctx['tipo'] ?? '');
    $origen = (string) ($ctx['origen'] ?? '');

    $datos = [];
    $motivos = [];

    $idx = [];
    foreach (array_keys($schema) as $realCol) {
        $idx[lev_col_norm($realCol)] = $realCol;
    }
    $real = static fn (string $cand): ?string => $idx[lev_col_norm($cand)] ?? null;

    $escribible = static function (string $c) use ($schema): bool {
        $m = $schema[$c] ?? null;
        if (!$m) {
            return false;
        }
        if (!empty($m['auto'])) {
            return false;
        }
        if (!empty($m['pk']) && lev_col_kind((string) $m['tipo']) === 'int') {
            return false;
        }

        return true;
    };
    $texto = static function (array $m, string $s): string {
        if (preg_match('/\((\d+)\)/', (string) $m['tipo'], $mm)) {
            $max = (int) $mm[1];
            if ($max > 0 && mb_strlen($s) > $max) {
                $s = mb_substr($s, 0, $max);
            }
        }

        return $s;
    };
    $enumPick = static function (array $enum, array $prefs) {
        foreach ($prefs as $p) {
            foreach ($enum as $e) {
                if (stripos($e, $p) !== false) {
                    return $e;
                }
            }
        }

        return $enum ? $enum[0] : null;
    };
    $poner = static function (array $cands, $valor, string $motivo, bool $todas = false) use (&$datos, &$motivos, $schema, $escribible, $real): void {
        foreach ($cands as $cand) {
            $c = $real($cand);
            if ($c === null || array_key_exists($c, $datos) || !$escribible($c)) {
                continue;
            }
            $val = is_callable($valor) ? $valor($schema[$c]) : $valor;
            if ($val === null || $val === '') {
                continue;
            }
            $datos[$c] = $val;
            $motivos[$c] = $motivo;
            if (!$todas) {
                return;
            }
        }
    };
    $existe = static function (array $cands) use ($escribible, $real): ?string {
        foreach ($cands as $cand) {
            $c = $real($cand);
            if ($c !== null && $escribible($c)) {
                return $c;
            }
        }

        return null;
    };

    // 1 · Nombre (una columna, o nombre + apellidos por separado).
    $nombrePila = trim((string) ($v['nombre'] ?? ''));
    $apellidos = trim((string) ($v['apellidos'] ?? ''));
    $nombreCompleto = trim($nombrePila . ' ' . $apellidos);
    $colPila = $existe(['nombre', 'first_name', 'firstname', 'nombre_pila', 'given_name']);
    $colAp1 = $existe(['apellido1', 'apellidos1', 'primer_apellido', 'last_name', 'last_name1', 'surname', 'surname1', 'apellido', 'apellidos']);
    $colAp2 = $existe(['apellido2', 'apellidos2', 'segundo_apellido', 'second_surname', 'last_name2', 'surname2']);

    if ($colPila !== null && ($colAp1 !== null || $colAp2 !== null)) {
        // Si el formulario ya trae apellidos, se respetan; si no, se parte el nombre.
        if ($apellidos !== '') {
            $ap1 = $apellidos;
            $ap2 = '';
        } else {
            [$nombrePila, $ap1, $ap2] = lev_nombre_partir($nombreCompleto);
        }
        if ($colAp2 === null && $ap2 !== '') {
            $ap1 = trim($ap1 . ' ' . $ap2);
            $ap2 = '';
        }
        $poner([$colPila], static fn (array $m) => $texto($m, $nombrePila), 'nombre');
        if ($colAp1 !== null) {
            $poner([$colAp1], static fn (array $m) => $texto($m, $ap1), 'primer apellido');
        }
        if ($colAp2 !== null) {
            $poner([$colAp2], static fn (array $m) => $texto($m, $ap2), 'segundo apellido');
        }
        $poner(['name', 'nombre_completo', 'full_name', 'razon_social', 'cliente', 'titulo'], static fn (array $m) => $texto($m, $nombreCompleto), 'nombre completo', true);
    } else {
        $poner(['name', 'nombre', 'razon_social', 'full_name', 'nombre_completo', 'cliente', 'titulo'], static fn (array $m) => $texto($m, $nombreCompleto), 'nombre');
    }

    // 2 · Teléfono, email, documento, dirección.
    $poner(['phone', 'telefono', 'tel', 'mobile', 'movil', 'phone1', 'telefono1'], static fn (array $m) => $texto($m, (string) ($v['telefono'] ?? '')), 'teléfono');
    $poner(['email', 'correo', 'mail', 'email1'], static fn (array $m) => $texto($m, (string) ($v['email'] ?? '')), 'email');
    $poner(['nif', 'dni', 'nie', 'dni_nie', 'documento', 'cif', 'tax_id', 'nif_cif', 'numero_documento'], static fn (array $m) => $texto($m, (string) ($v['nif'] ?? '')), 'DNI/NIF', true);
    $poner(['address', 'direccion', 'domicilio', 'calle'], static fn (array $m) => $texto($m, (string) ($v['direccion'] ?? '')), 'dirección');
    $poner(['notes', 'notas', 'observaciones', 'comentarios'], static fn (array $m) => $texto($m, (string) ($v['notas'] ?? '')), 'notas');

    // 3 · Etapa del ciclo de vida: el Taller filtra por lifecycle_stage='cliente'.
    $poner(['lifecycle_stage', 'etapa', 'stage', 'ciclo_vida'], static function (array $m) use ($enumPick) {
        $k = lev_col_kind((string) $m['tipo']);
        if ($k === 'enum') {
            return $enumPick((array) $m['enum'], ['cliente', 'client', 'customer']);
        }
        if ($k === 'text') {
            return 'cliente';
        }

        return null;
    }, 'etapa', true);

    // 4 · Tipo y origen (solo columnas de texto/enum).
    if ($tipo !== '') {
        $poner(['tipo', 'type', 'tipo_cliente', 'client_type', 'segmento'], static function (array $m) use ($tipo, $texto, $enumPick) {
            $k = lev_col_kind((string) $m['tipo']);
            if ($k === 'enum') {
                return $enumPick((array) $m['enum'], ['particular', 'cliente']);
            }
            if ($k !== 'text') {
                return null;
            }

            return $texto($m, $tipo);
        }, 'tipo');
    }
    if ($origen !== '') {
        $poner(['origen', 'source', 'origin', 'procedencia', 'canal'], static function (array $m) use ($origen, $texto, $enumPick) {
            $k = lev_col_kind((string) $m['tipo']);
            if ($k === 'enum') {
                return $enumPick((array) $m['enum'], ['otro', 'manual', 'web']);
            }
            if ($k !== 'text') {
                return null;
            }

            return $texto($m, $origen);
        }, 'origen');
    }

    // 5 · Propiedad del registro (para que aparezca en listados filtrados por usuario).
    $poner(['user_id', 'owner_id', 'assigned_to', 'assigned_user_id', 'responsable_id', 'agente_id', 'comercial_id', 'created_by', 'usuario_id'], static function (array $m) use ($uid, $uname, $texto) {
        $k = lev_col_kind((string) $m['tipo']);
        if ($k === 'int' || $k === 'float') {
            return $uid > 0 ? $uid : null;
        }
        if ($k === 'text') {
            return $uname !== '' ? $texto($m, $uname) : null;
        }

        return null;
    }, 'propiedad', true);

    // 6 · Estado activo.
    $poner(['estado', 'status', 'activo', 'active', 'is_active', 'enabled', 'habilitado'], static function (array $m) use ($enumPick, $texto) {
        $k = lev_col_kind((string) $m['tipo']);
        if ($k === 'bool' || $k === 'int' || $k === 'float') {
            return 1;
        }
        if ($k === 'enum') {
            return $enumPick((array) $m['enum'], ['activ', 'alta', 'vigente']);
        }
        if ($k === 'text') {
            return $texto($m, 'activo');
        }

        return null;
    }, 'estado', true);

    // 7 · Borrado lógico: explícito.
    foreach (['deleted_at', 'fecha_baja', 'archived_at'] as $c) {
        if (isset($schema[$c]) && !array_key_exists($c, $datos) && $escribible($c) && empty($schema[$c]['notnull'])) {
            $datos[$c] = null;
            $motivos[$c] = 'sin borrar';
        }
    }
    $poner(['is_deleted', 'deleted', 'borrado', 'eliminado', 'archivado', 'is_archived'], static function (array $m) {
        $k = lev_col_kind((string) $m['tipo']);

        return ($k === 'bool' || $k === 'int' || $k === 'float') ? 0 : null;
    }, 'sin borrar', true);

    // 8 · Fechas.
    $fecha = static function (array $m) use ($ahora, $hoy) {
        $k = lev_col_kind((string) $m['tipo']);
        if ($k === 'date') {
            return $hoy;
        }
        if ($k === 'int' || $k === 'float') {
            return strtotime($ahora) ?: time();
        }

        return ($k === 'datetime' || $k === 'text') ? $ahora : null;
    };
    $poner(['created_at', 'fecha_alta', 'created', 'fecha_creacion', 'date_created'], $fecha, 'fecha de alta', true);
    $poner(['updated_at', 'modified_at', 'updated', 'fecha_modificacion'], $fecha, 'fecha de modificación', true);

    // 9 · Red de seguridad: NOT NULL sin valor por defecto.
    foreach ($schema as $c => $m) {
        if (array_key_exists($c, $datos) || !$escribible($c)) {
            continue;
        }
        if (empty($m['notnull'])) {
            continue;
        }
        if ($m['default'] !== null && $m['default'] !== '') {
            continue;
        }
        $k = lev_col_kind((string) $m['tipo']);
        if ($k === 'int' || $k === 'float' || $k === 'bool') {
            $val = 0;
        } elseif ($k === 'datetime') {
            $val = $ahora;
        } elseif ($k === 'date') {
            $val = $hoy;
        } elseif ($k === 'time') {
            $val = '00:00:00';
        } elseif ($k === 'enum') {
            $val = !empty($m['enum']) ? $m['enum'][0] : '';
        } else {
            $val = '';
        }
        $datos[$c] = $val;
        $motivos[$c] = 'obligatoria (valor neutro)';
    }

    return ['datos' => $datos, 'motivos' => $motivos];
}

/** URL de la ficha de un cliente del CRM. */
function lev_cliente_url(int $id): string
{
    return 'admin.php?view=clientes&modo=detalle&id=' . $id . '&tab=vista_general';
}

/** Nombre visible de una fila de `clients` (una columna o nombre+apellidos). */
function lev_cliente_nombre_fila(array $fila): string
{
    $idx = [];
    foreach (array_keys($fila) as $col) {
        $idx[lev_col_norm((string) $col)] = $col;
    }
    $val = static function (array $cands) use ($idx, $fila): string {
        foreach ($cands as $cand) {
            $c = $idx[lev_col_norm((string) $cand)] ?? null;
            if ($c !== null && trim((string) ($fila[$c] ?? '')) !== '') {
                return trim((string) $fila[$c]);
            }
        }

        return '';
    };
    foreach (['name', 'nombre_completo', 'full_name', 'razon_social', 'cliente', 'titulo'] as $c) {
        $v = $val([$c]);
        if ($v !== '') {
            return $v;
        }
    }
    $partes = [];
    foreach ([['nombre', 'first_name', 'nombre_pila'], ['apellido1', 'primer_apellido', 'last_name', 'last_name1', 'surname', 'apellidos'], ['apellido2', 'segundo_apellido', 'last_name2']] as $grupo) {
        $v = $val($grupo);
        if ($v !== '') {
            $partes[] = $v;
        }
    }

    return trim(implode(' ', $partes));
}
