<?php
/**
 * Lista de espera de vehículos · capa de datos y vocabulario.
 *
 * REGLA: la vista compone; `lib.php` lee, escribe y normaliza. Todo con el
 * prefijo del módulo (`gtlev_`) porque el core carga este fichero en el MISMO
 * espacio global que el resto de módulos.
 *
 * Este módulo NO modifica a otros. Se relaciona con dos superficies del CRM:
 *  - Clientes del core (tabla `clients`): «Convertir a cliente» crea el contacto
 *    leyendo el esquema REAL de la tabla (patrón de captación) o reutiliza el que
 *    ya exista con el mismo DNI, teléfono o email.
 *  - Taller (`gestion_taller`): «Enviar a Taller» saca la entrada del listado
 *    («En recepción», sin borrar nada) y abre la Recepción con sus datos. Cliente y
 *    vehículo se crean (sin duplicar) al guardar la orden (`save_order` con `lev_id`),
 *    y entonces la entrada pasa a «En taller». Si la recepción se abandona sin
 *    guardar, la entrada vuelve a la lista con su estado anterior.
 */

declare(strict_types=1);

/* ───────────────────────── Vocabulario (listas blancas) ──────────────────── */

/** Tipos de vehículo admitidos. @return array<string,string> */
function gtlev_tipos_vehiculo(): array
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
function gtlev_tipos_vehiculo_iconos(): array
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
function gtlev_tipos_sin_matricula(): array
{
    return ['bicicleta', 'patinete', 'otro'];
}

/** Prioridades del módulo (las que pidió el negocio: alta / neutra / baja). */
function gtlev_prioridades(): array
{
    return [
        'alta' => 'Alta',
        'neutra' => 'Neutra',
        'baja' => 'Baja',
    ];
}

/** Tono semántico de cada prioridad (la primitiva lo traduce a color). */
function gtlev_prioridad_tonos(): array
{
    return [
        'alta' => 'warning',   // triángulo naranja
        'neutra' => 'neutral', // gris
        'baja' => 'info',      // azul
    ];
}

/** Prioridad del módulo → prioridad del Taller (`gt_priority_options`). */
function gtlev_prioridad_taller(string $prioridad): string
{
    return [
        'alta' => 'alta',
        'neutra' => 'media',
        'baja' => 'baja',
    ][$prioridad] ?? 'media';
}

/** Estados de seguimiento dentro de la lista de espera. */
function gtlev_estados(): array
{
    return [
        'nuevo' => 'Nuevo',
        'contactado' => 'Contactado',
        'presupuestado' => 'Presupuestado',
        'citado' => 'Citado',
        'listo' => 'Listo para entrar',
        'en_recepcion' => 'En recepción',
        'en_taller' => 'En taller',
        'descartado' => 'Descartado',
    ];
}

/** Tono semántico de cada estado. */
function gtlev_estado_tonos(): array
{
    return [
        'nuevo' => 'neutral',
        'contactado' => 'info',
        'presupuestado' => 'special',
        'citado' => 'warning',
        'listo' => 'success',
        'en_recepcion' => 'info',
        'en_taller' => 'success',
        'descartado' => 'danger',
    ];
}

/** Origen del contacto. */
function gtlev_origenes(): array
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
function gtlev_navegacion(): array
{
    return [
        ['view' => 'gtlev_lista', 'label' => 'Lista de espera'],
        ['view' => 'gtlev_ajustes', 'label' => 'Ajustes'],
    ];
}

/** Ordenaciones admitidas: clave => [label, sql]. */
function gtlev_ordenes(): array
{
    return [
        'prioridad_desc' => ['label' => 'Prioridad y plazo', 'sql' => "CASE prioridad WHEN 'alta' THEN 0 WHEN 'neutra' THEN 1 ELSE 2 END ASC, (plazo_fecha IS NULL) ASC, plazo_fecha ASC, created_at DESC"],
        'plazo_asc' => ['label' => 'Plazo más próximo', 'sql' => '(plazo_fecha IS NULL) ASC, plazo_fecha ASC, created_at DESC'],
        'reciente_desc' => ['label' => 'Más recientes', 'sql' => 'created_at DESC'],
        'antiguo_asc' => ['label' => 'Más antiguos', 'sql' => 'created_at ASC'],
    ];
}

/** Etiquetas de las ordenaciones, en la forma que espera `ListSort`. */
function gtlev_orden_opciones(): array
{
    $opciones = [];
    foreach (gtlev_ordenes() as $clave => $definicion) {
        $opciones[$clave] = (string) $definicion['label'];
    }

    return $opciones;
}

/** Tamaños de página admitidos por el listado. */
function gtlev_tamanos_pagina(): array
{
    return [10, 25, 50];
}

/** Normaliza el tamaño de página pedido por la URL (evita que `?per_page=999` tumbe CoreList). */
function gtlev_tamano_pagina(string $parametro): int
{
    $permitidos = gtlev_tamanos_pagina();
    $pedido = (int) ($_GET[$parametro] ?? 0);

    return in_array($pedido, $permitidos, true) ? $pedido : $permitidos[0];
}

/* ───────────────────────────── Utilidades ────────────────────────────────── */

/** Marca de tiempo actual en formato del CRM. */
function gtlev_now(): string
{
    return date('Y-m-d H:i:s');
}

/** Teléfono normalizado (solo dígitos, sin prefijo local) para deduplicar. */
function gtlev_norm_tel(string $tel): string
{
    $solo = preg_replace('/\D+/', '', $tel) ?? '';
    // Quita prefijo internacional español para comparar 600123123 == +34600123123.
    if (strlen($solo) > 9 && str_starts_with($solo, '34')) {
        $solo = substr($solo, 2);
    }

    return $solo;
}

/** Email normalizado (minúsculas, recortado) para deduplicar. */
function gtlev_norm_email(string $email): string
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
function gtlev_plazo_estado(?string $plazoFecha): array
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
 * en SQL con sentencias preparadas; el orden se resuelve contra `gtlev_ordenes()`.
 *
 * @return array{rows: list<array<string,mixed>>, total: int, page: int}
 */
function gtlev_listar_entradas(
    PDO $pdo,
    string $busqueda,
    string $tipo,
    string $prioridad,
    string $estado,
    string $orden,
    int $pagina,
    int $porPagina
): array {
    $ordenes = gtlev_ordenes();
    $ordenSql = (string) ($ordenes[$orden]['sql'] ?? $ordenes['prioridad_desc']['sql']);

    $where = ['deleted_at IS NULL'];
    $parametros = [];

    if ($busqueda !== '') {
        // Un marcador por aparición: MySQL con prepares nativos no admite repetirlos.
        $where[] = '(cli_nombre LIKE :q_a OR cli_apellidos LIKE :q_b OR cli_telefono LIKE :q_c OR veh_matricula LIKE :q_d OR veh_marca LIKE :q_e OR veh_modelo LIKE :q_f)';
        foreach (['a', 'b', 'c', 'd', 'e', 'f'] as $qi) {
            $parametros[':q_' . $qi] = '%' . $busqueda . '%';
        }
    }
    if (array_key_exists($tipo, gtlev_tipos_vehiculo())) {
        $where[] = 'veh_tipo = :tipo';
        $parametros[':tipo'] = $tipo;
    }
    if (array_key_exists($prioridad, gtlev_prioridades())) {
        $where[] = 'prioridad = :prioridad';
        $parametros[':prioridad'] = $prioridad;
    }
    if (array_key_exists($estado, gtlev_estados())) {
        $where[] = 'estado = :estado';
        $parametros[':estado'] = $estado;
    } else {
        // Sin filtro de estado, la bandeja muestra solo lo que sigue esperando: lo
        // enviado a la recepción o ya en el taller sale de la lista (se ve filtrando).
        $where[] = 'estado NOT IN (:fuera_a, :fuera_b)';
        [$parametros[':fuera_a'], $parametros[':fuera_b']] = gtlev_estados_fuera_lista();
    }
    $condiciones = implode(' AND ', $where);

    $conteo = $pdo->prepare("SELECT COUNT(*) FROM gtlev_entradas WHERE {$condiciones}");
    $conteo->execute($parametros);
    $total = (int) $conteo->fetchColumn();

    $porPagina = max(1, $porPagina);
    $ultimaPagina = max(1, (int) ceil($total / $porPagina));
    $pagina = min(max(1, $pagina), $ultimaPagina);
    $desplazamiento = ($pagina - 1) * $porPagina;

    $consulta = $pdo->prepare(
        "SELECT * FROM gtlev_entradas
          WHERE {$condiciones}
       ORDER BY {$ordenSql}
          LIMIT {$porPagina} OFFSET {$desplazamiento}"
    );
    $consulta->execute($parametros);
    $filas = $consulta->fetchAll(PDO::FETCH_ASSOC) ?: [];

    return ['rows' => gtlev_preparar_filas($filas), 'total' => $total, 'page' => $pagina];
}

/**
 * Añade a cada fila los campos YA FORMATEADOS que pinta el listado (labels,
 * tonos, semáforo del plazo, identificador de vehículo). Solo datos, sin piel.
 *
 * @param list<array<string,mixed>> $filas
 * @return list<array<string,mixed>>
 */
function gtlev_preparar_filas(array $filas): array
{
    $tipos = gtlev_tipos_vehiculo();
    $iconos = gtlev_tipos_vehiculo_iconos();
    $prioridades = gtlev_prioridades();
    $prioridadTonos = gtlev_prioridad_tonos();
    $estados = gtlev_estados();
    $estadoTonos = gtlev_estado_tonos();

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

        $plazo = gtlev_plazo_estado((string) ($fila['plazo_fecha'] ?? ''));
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
        $fila['en_recepcion'] = $estado === 'en_recepcion';

        return $fila;
    }, $filas);
}

/* ─────────────────── Vínculo con las órdenes de trabajo ─────────────────── */

/** Matrícula normalizada para comparar (mayúsculas, sin espacios ni guiones). */
function gtlev_norm_matricula(string $matricula): string
{
    return preg_replace('/[\s\-]+/', '', strtoupper(trim($matricula))) ?? '';
}

/**
 * Orden de trabajo del Taller en la que se convirtió la entrada, o `null`.
 *
 * Si la orden se registró desde la Recepción de la entrada (`lev_id`), queda
 * guardada en `orden_id`. Si no, el vínculo se deduce: primera orden abierta desde
 * el día de alta de la entrada para el mismo vehículo (matrícula normalizada; si no
 * hay, bastidor) o, sin matrícula ni bastidor, para el cliente ya vinculado; nunca
 * una orden que ya pertenece a otra entrada (el mismo coche puede volver el mismo día).
 *
 * @return array{id:int, public_code:string, status:string, created_at:string}|null
 */
function gtlev_orden_de_entrada(PDO $pdo, array $entrada): ?array
{
    gtlev_ensure_schema($pdo);
    $ordenId = (int) ($entrada['orden_id'] ?? 0);
    if ($ordenId > 0) {
        try {
            $st = $pdo->prepare('SELECT id, public_code, status, created_at, vehicle_id FROM mod_gt_work_orders WHERE id = ? LIMIT 1');
            $st->execute([$ordenId]);
            $fila = $st->fetch(PDO::FETCH_ASSOC);
            if (is_array($fila)) {
                return ['id' => (int) $fila['id'], 'public_code' => (string) ($fila['public_code'] ?? ''), 'status' => (string) ($fila['status'] ?? ''), 'created_at' => (string) ($fila['created_at'] ?? ''), 'vehicle_id' => (int) ($fila['vehicle_id'] ?? 0)];
            }
        } catch (Throwable $e) {
            // Orden borrada o tabla ausente: se intenta deducir.
        }
    }
    $desde = substr(trim((string) ($entrada['created_at'] ?? '')), 0, 10);
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $desde)) {
        $desde = '1970-01-01';
    }
    $matricula = gtlev_norm_matricula((string) ($entrada['veh_matricula'] ?? ''));
    $vin = strtoupper(trim((string) ($entrada['veh_vin'] ?? '')));
    $clienteId = (int) ($entrada['cliente_id'] ?? 0);

    $base = 'SELECT o.id, o.public_code, o.status, o.created_at, o.vehicle_id
               FROM mod_gt_work_orders o
               JOIN mod_gt_vehicles v ON v.id = o.vehicle_id
              WHERE o.created_at >= :desde
                AND o.id NOT IN (SELECT e.orden_id FROM gtlev_entradas e WHERE e.orden_id IS NOT NULL AND e.id <> :yo)
                AND ';
    if ($matricula !== '') {
        $sql = $base . "REPLACE(REPLACE(UPPER(v.plate), ' ', ''), '-', '') = :clave";
        $clave = $matricula;
    } elseif ($vin !== '') {
        $sql = $base . 'UPPER(v.vin) = :clave';
        $clave = $vin;
    } elseif ($clienteId > 0) {
        $sql = $base . 'o.client_id = :clave';
        $clave = $clienteId;
    } else {
        return null;
    }

    try {
        $consulta = $pdo->prepare($sql . ' ORDER BY o.id ASC LIMIT 1');
        $consulta->bindValue(':desde', $desde);
        $consulta->bindValue(':yo', (int) ($entrada['id'] ?? 0), PDO::PARAM_INT);
        $consulta->bindValue(':clave', $clave, is_int($clave) ? PDO::PARAM_INT : PDO::PARAM_STR);
        $consulta->execute();
        $fila = $consulta->fetch(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        return null;
    }
    if (!is_array($fila)) {
        return null;
    }

    return [
        'id' => (int) $fila['id'],
        'public_code' => (string) ($fila['public_code'] ?? ''),
        'status' => (string) ($fila['status'] ?? ''),
        'created_at' => (string) ($fila['created_at'] ?? ''),
    ];
}

/**
 * Deja la entrada en «En taller» porque ya tiene orden de trabajo. Sirve tanto
 * para la sincronización al leer como para un enganche explícito desde la
 * Recepción (`save_order` con `lev_id`).
 */
function gtlev_vincular_orden(PDO $pdo, int $entradaId, string $fechaOrden = '', int $clienteId = 0, int $ordenId = 0): bool
{
    if ($entradaId <= 0) {
        return false;
    }
    gtlev_ensure_schema($pdo);
    $ahora = gtlev_now();
    $enviado = trim($fechaOrden) !== '' ? trim($fechaOrden) : $ahora;
    try {
        $sentencia = $pdo->prepare(
            'UPDATE gtlev_entradas
                SET estado = :estado,
                    estado_previo = NULL,
                    recepcion_ping_at = NULL,
                    cliente_id = COALESCE(cliente_id, :cid),
                    orden_id = COALESCE(orden_id, :oid),
                    taller_enviado_at = COALESCE(taller_enviado_at, :enviado),
                    updated_at = :ahora
              WHERE id = :id AND deleted_at IS NULL AND estado <> :descartado'
        );
        $sentencia->execute([
            ':estado' => 'en_taller',
            ':cid' => $clienteId > 0 ? $clienteId : null,
            ':oid' => $ordenId > 0 ? $ordenId : null,
            ':enviado' => $enviado,
            ':ahora' => $ahora,
            ':id' => $entradaId,
            ':descartado' => 'descartado',
        ]);

        return $sentencia->rowCount() > 0;
    } catch (Throwable $e) {
        error_log('[gestion_taller] vincular_orden: ' . $e->getMessage());

        return false;
    }
}

/**
 * Sincroniza el estado de las entradas que ya se convirtieron en orden de
 * trabajo (siguen en «Nuevo», «Contactado», «Presupuestado»…). Se llama antes
 * de pintar lista, ficha, filtros y contadores. Solo recorre las entradas
 * todavía abiertas (la bandeja es corta), así que es barato repetirla.
 *
 * @return int Entradas actualizadas.
 */
function gtlev_sincronizar_ordenes(PDO $pdo): int
{
    gtlev_ensure_schema($pdo);
    try {
        $consulta = $pdo->prepare(
            'SELECT id, veh_matricula, veh_vin, cliente_id, orden_id, created_at
               FROM gtlev_entradas
              WHERE deleted_at IS NULL AND estado NOT IN (:en_taller, :descartado)'
        );
        $consulta->execute([':en_taller' => 'en_taller', ':descartado' => 'descartado']);
        $candidatas = $consulta->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        return 0;
    }

    $n = 0;
    foreach ($candidatas as $entrada) {
        $orden = gtlev_orden_de_entrada($pdo, $entrada);
        if ($orden !== null && gtlev_vincular_orden($pdo, (int) $entrada['id'], $orden['created_at'], 0, $orden['id'])) {
            $n++;
        }
    }
    // Recepciones abandonadas (pestaña cerrada sin guardar): vuelven a la lista.
    gtlev_devolver_caducadas($pdo);

    return $n;
}

/* ──────────── Recepción en curso: la entrada sale de la lista sin perderse ──────────── */

/** Estados que ya no están «esperando»: el listado no los muestra salvo que se filtre por ellos. @return list<string> */
function gtlev_estados_fuera_lista(): array
{
    return ['en_recepcion', 'en_taller'];
}

/** Segundos sin latido tras los que una recepción abierta se da por abandonada. */
function gtlev_recepcion_caducidad(): int
{
    return 300;
}

/** Columnas añadidas en 1.8.0 (estado previo, latido de la recepción y orden creada), también en caliente. */
function gtlev_ensure_schema(PDO $pdo): void
{
    static $hecho = [];
    $clave = spl_object_id($pdo);
    if (isset($hecho[$clave])) {
        return;
    }
    $hecho[$clave] = true;
    if (!function_exists('gt_ensure_column') && is_file(__DIR__ . '/settings.php')) {
        require_once __DIR__ . '/settings.php';
    }
    if (!function_exists('gt_ensure_column')) {
        return;
    }
    gt_ensure_column($pdo, 'gtlev_entradas', 'estado_previo', 'estado_previo TEXT NULL', 'estado_previo VARCHAR(20) NULL');
    gt_ensure_column($pdo, 'gtlev_entradas', 'recepcion_ping_at', 'recepcion_ping_at TEXT NULL', 'recepcion_ping_at DATETIME NULL');
    gt_ensure_column($pdo, 'gtlev_entradas', 'orden_id', 'orden_id INTEGER NULL', 'orden_id INT UNSIGNED NULL');
    gt_ensure_column($pdo, 'gtlev_entradas', 'necesita_sustitucion', 'necesita_sustitucion INTEGER NOT NULL DEFAULT 0', 'necesita_sustitucion TINYINT(1) NOT NULL DEFAULT 0');
}

/**
 * «Enviar a Taller» / recepción abierta: la entrada pasa a «En recepción» (fuera del
 * listado) guardando su estado anterior para poder devolverla, y renueva el latido.
 * No toca entradas ya en el taller ni descartadas. Sirve también de latido.
 */
function gtlev_marcar_en_recepcion(PDO $pdo, int $id): bool
{
    if ($id <= 0) {
        return false;
    }
    gtlev_ensure_schema($pdo);
    $ahora = gtlev_now();
    try {
        // Las expresiones que leen `estado` van antes de reasignarlo (MySQL evalúa SET de izquierda a derecha).
        $st = $pdo->prepare(
            'UPDATE gtlev_entradas
                SET estado_previo = CASE WHEN estado = :rec_a THEN estado_previo ELSE estado END,
                    updated_at = CASE WHEN estado = :rec_b THEN updated_at ELSE :ahora END,
                    estado = :rec_c,
                    taller_enviado_at = COALESCE(taller_enviado_at, :enviado),
                    recepcion_ping_at = :ping
              WHERE id = :id AND deleted_at IS NULL AND estado NOT IN (:en_taller, :descartado)'
        );
        $st->execute([
            ':rec_a' => 'en_recepcion',
            ':rec_b' => 'en_recepcion',
            ':ahora' => $ahora,
            ':rec_c' => 'en_recepcion',
            ':enviado' => $ahora,
            ':ping' => $ahora,
            ':id' => $id,
            ':en_taller' => 'en_taller',
            ':descartado' => 'descartado',
        ]);
        if ($st->rowCount() > 0) {
            return true;
        }
        // MySQL cuenta solo filas cambiadas: un latido en el mismo segundo no cambia nada, pero vale.
        $ya = $pdo->prepare('SELECT COUNT(*) FROM gtlev_entradas WHERE id = ? AND deleted_at IS NULL AND estado = ?');
        $ya->execute([$id, 'en_recepcion']);

        return (int) $ya->fetchColumn() > 0;
    } catch (Throwable $e) {
        error_log('[gestion_taller] marcar_en_recepcion: ' . $e->getMessage());

        return false;
    }
}

/** Recepción cancelada o abandonada sin guardar: la entrada vuelve a la lista con su estado anterior. */
function gtlev_devolver_a_lista(PDO $pdo, int $id): bool
{
    if ($id <= 0) {
        return false;
    }
    gtlev_ensure_schema($pdo);
    try {
        // `estado` se asigna antes de vaciar `estado_previo` (orden de SET de MySQL).
        $st = $pdo->prepare(
            'UPDATE gtlev_entradas
                SET estado = COALESCE(estado_previo, :nuevo),
                    estado_previo = NULL,
                    taller_enviado_at = NULL,
                    recepcion_ping_at = NULL,
                    updated_at = :ahora
              WHERE id = :id AND deleted_at IS NULL AND estado = :rec'
        );
        $st->execute([':nuevo' => 'nuevo', ':ahora' => gtlev_now(), ':id' => $id, ':rec' => 'en_recepcion']);

        return $st->rowCount() > 0;
    } catch (Throwable $e) {
        error_log('[gestion_taller] devolver_a_lista: ' . $e->getMessage());

        return false;
    }
}

/** Devuelve a la lista las entradas «En recepción» cuya recepción dejó de dar latido. @return int Devueltas. */
function gtlev_devolver_caducadas(PDO $pdo): int
{
    gtlev_ensure_schema($pdo);
    $limite = date('Y-m-d H:i:s', time() - gtlev_recepcion_caducidad());
    try {
        $st = $pdo->prepare(
            'SELECT id FROM gtlev_entradas
              WHERE deleted_at IS NULL AND estado = :rec
                AND COALESCE(recepcion_ping_at, taller_enviado_at, updated_at) < :limite'
        );
        $st->execute([':rec' => 'en_recepcion', ':limite' => $limite]);
        $ids = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN) ?: []);
    } catch (Throwable $e) {
        return 0;
    }
    $n = 0;
    foreach ($ids as $id) {
        if (gtlev_devolver_a_lista($pdo, $id)) {
            $n++;
        }
    }

    return $n;
}

/** Color escrito en la entrada («Rojo», «gris plata»…) → hexadecimal para el selector de la Recepción ('' si no se reconoce). */
function gtlev_color_hex(string $color): string
{
    $c = mb_strtolower(trim($color), 'UTF-8');
    if ($c === '') {
        return '';
    }
    if (preg_match('/^#[0-9a-f]{6}$/', $c)) {
        return $c;
    }
    $mapa = [
        'blanc' => '#f4f4f4', 'negr' => '#1b1b1b', 'gris' => '#808080', 'plat' => '#c0c0c0', 'rojo' => '#b3261e',
        'roja' => '#b3261e', 'granate' => '#7b1e2b', 'azul' => '#1f4e9c', 'verde' => '#2e7d32', 'amarill' => '#f2c200',
        'naranja' => '#e67e22', 'marr' => '#6d4c41', 'beige' => '#d8c7a3', 'dorad' => '#c9a227', 'morad' => '#6a3d9a',
        'violeta' => '#6a3d9a', 'rosa' => '#d81b60', 'celeste' => '#6fb7e0', 'burdeos' => '#6d1a2a',
    ];
    foreach ($mapa as $raiz => $hex) {
        if (str_contains($c, $raiz)) {
            return $hex;
        }
    }

    return '';
}

/** Cuenta de entradas activas por estado (para el widget de dashboard). */
function gtlev_contar_por_estado(PDO $pdo): array
{
    gtlev_sincronizar_ordenes($pdo);
    $out = [];
    try {
        $stmt = $pdo->query('SELECT estado, COUNT(*) AS n FROM gtlev_entradas WHERE deleted_at IS NULL GROUP BY estado');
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
function gtlev_listar_usuarios(PDO $pdo): array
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
function gtlev_obtener_entrada(PDO $pdo, int $id): ?array
{
    if ($id <= 0) {
        return null;
    }
    $consulta = $pdo->prepare('SELECT * FROM gtlev_entradas WHERE id = :id AND deleted_at IS NULL LIMIT 1');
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
function gtlev_validar_entrada(array $entrada): array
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
    if (!array_key_exists($tipo, gtlev_tipos_vehiculo())) {
        return ['ok' => false, 'error' => 'El tipo de vehículo no pertenece al catálogo del módulo.', 'data' => []];
    }
    // La matrícula es obligatoria solo para vehículos que suelen llevarla.
    if ($matricula === '' && !in_array($tipo, gtlev_tipos_sin_matricula(), true)) {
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
    if (!array_key_exists($prioridad, gtlev_prioridades())) {
        $prioridad = 'neutra';
    }
    if (!array_key_exists($estado, gtlev_estados())) {
        $estado = 'nuevo';
    }
    if (!array_key_exists($origen, gtlev_origenes())) {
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
            'cli_tel_norm' => gtlev_norm_tel($telefono),
            'cli_email_norm' => gtlev_norm_email($email),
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
            'necesita_sustitucion' => !empty($entrada['necesita_sustitucion']) && (string) $entrada['necesita_sustitucion'] !== '0' ? 1 : 0,
        ],
    ];
}

/**
 * Matrícula que se enviará al Taller. El Taller exige matrícula para crear el
 * vehículo; para motos/bicis sin matrícula se genera un código sustituto estable
 * a partir del VIN o del id de la entrada. (Decisión de producto.)
 */
function gtlev_matricula_para_taller(array $entrada): string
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
function gtlev_apellido_verificacion(array $entrada): string
{
    $ap = trim((string) ($entrada['cli_apellidos'] ?? ''));
    if ($ap !== '') {
        return $ap;
    }
    $nombre = trim((string) ($entrada['cli_nombre'] ?? ''));
    $tokens = preg_split('/\s+/u', $nombre) ?: [];

    return count($tokens) > 1 ? (string) end($tokens) : ($nombre !== '' ? $nombre : 'cliente');
}

/* ──────── Vehículo de la entrada (se usa al guardar la Recepción con lev_id) ──────── */

/** Carga la sección Vehículos (tipos, ficha, km). */
function gtlev_cargar_vehiculos(): bool
{
    if (!function_exists('gtv_guardar') && is_file(__DIR__ . '/vehiculos_acciones.php')) {
        require_once __DIR__ . '/vehiculos_acciones.php';
    }

    return function_exists('gtv_tipos') && function_exists('gtv_guardar');
}

/** Tipo de la lista de espera → tipo del taller (sección Vehículos / Recepción). */
function gtlev_tipo_taller(string $tipo): string
{
    $mapa = ['coche' => 'turismo', 'moto' => 'moto', 'bicicleta' => 'bicicleta', 'furgoneta' => 'furgoneta', 'patinete' => 'patinete', 'otro' => 'otro'];
    if (isset($mapa[$tipo])) {
        return $mapa[$tipo];
    }
    if (gtlev_cargar_vehiculos() && isset(gtv_tipos()[$tipo])) {
        return $tipo;
    }

    return 'turismo';
}

/** Vehículo de la sección Vehículos que corresponde a la entrada (matrícula normalizada o bastidor), o `null`. */
function gtlev_vehiculo_de_entrada(PDO $pdo, array $entrada): ?array
{
    if (!gtlev_cargar_vehiculos()) {
        return null;
    }
    $mat = gtv_norm_matricula((string) ($entrada['veh_matricula'] ?? ''));
    $vin = strtoupper(trim((string) ($entrada['veh_vin'] ?? '')));
    try {
        if ($mat !== '') {
            $st = $pdo->prepare('SELECT * FROM mod_gt_vehicles WHERE ' . gtv_sql_norm('plate') . ' = ? ORDER BY id ASC LIMIT 1');
            $st->execute([$mat]);
            $fila = $st->fetch(PDO::FETCH_ASSOC);
            if (is_array($fila)) {
                return $fila;
            }
        }
        if ($vin !== '') {
            $st = $pdo->prepare('SELECT * FROM mod_gt_vehicles WHERE UPPER(vin) = ? ORDER BY id ASC LIMIT 1');
            $st->execute([$vin]);
            $fila = $st->fetch(PDO::FETCH_ASSOC);
            if (is_array($fila)) {
                return $fila;
            }
        }
    } catch (Throwable $e) {
        error_log('[gestion_taller] vehiculo_de_entrada: ' . $e->getMessage());
    }

    return null;
}

/**
 * Deja el vehículo de la entrada en la sección Vehículos. Si ya existe (misma
 * matrícula o bastidor) se reutiliza: solo se rellenan sus huecos vacíos (año,
 * color, bastidor, km) y NO se cambia su propietario. Si no existe, se crea con
 * `gtv_guardar()` (ficha incluida) sin redirigir a su ficha. Lo llama `save_order`
 * al registrar la recepción de una entrada de la lista de espera.
 *
 * @return array{ok:bool, error?:string, vehicle_id?:int, existia?:bool, ajeno?:bool, propietario?:string, plate?:string}
 */
function gtlev_asegurar_vehiculo(PDO $pdo, array $entrada, int $clientId, ?int $uid): array
{
    if (!gtlev_cargar_vehiculos()) {
        return ['ok' => false, 'error' => 'La sección Vehículos del taller no está disponible.'];
    }
    gtv_ensure_schema($pdo);
    $tipo = gtlev_tipo_taller((string) ($entrada['veh_tipo'] ?? ''));
    $mat = gtv_norm_matricula((string) ($entrada['veh_matricula'] ?? ''));
    $vin = strtoupper(trim((string) ($entrada['veh_vin'] ?? '')));
    $anio = (int) ($entrada['veh_anio'] ?? 0);
    $km = (int) ($entrada['veh_km'] ?? 0);
    $color = trim((string) ($entrada['veh_color'] ?? ''));

    $existente = gtlev_vehiculo_de_entrada($pdo, $entrada);
    if ($existente !== null) {
        $vid = (int) $existente['id'];
        $sets = [];
        $vals = [];
        $cambios = [];
        if ((int) ($existente['model_year'] ?? 0) <= 0 && $anio > 0) {
            $sets[] = 'model_year = ?';
            $vals[] = $anio;
            $cambios[] = ['campo' => 'Año', 'antes' => '—', 'despues' => (string) $anio];
        }
        if (trim((string) ($existente['color'] ?? '')) === '' && $color !== '') {
            $sets[] = 'color = ?';
            $vals[] = mb_substr($color, 0, 40);
            $cambios[] = ['campo' => 'Color', 'antes' => '—', 'despues' => $color];
        }
        if (trim((string) ($existente['vin'] ?? '')) === '' && $vin !== '') {
            $dup = $pdo->prepare('SELECT COUNT(*) FROM mod_gt_vehicles WHERE UPPER(vin) = ? AND id <> ?');
            $dup->execute([$vin, $vid]);
            if ((int) $dup->fetchColumn() === 0) {
                $sets[] = 'vin = ?';
                $vals[] = mb_substr($vin, 0, 40);
                $cambios[] = ['campo' => 'Bastidor / nº de serie', 'antes' => '—', 'despues' => $vin];
            }
        }
        try {
            if ($sets !== []) {
                $vals[] = $vid;
                $pdo->prepare('UPDATE mod_gt_vehicles SET ' . implode(', ', $sets) . ' WHERE id = ?')->execute($vals);
            }
            // Sin ficha técnica todavía: se crea con el tipo de la entrada.
            $f = $pdo->prepare('SELECT COUNT(*) FROM mod_gt_veh_ficha WHERE vehicle_id = ?');
            $f->execute([$vid]);
            if ((int) $f->fetchColumn() === 0) {
                $ahora = gtv_now();
                $pdo->prepare('INSERT INTO mod_gt_veh_ficha (vehicle_id, tipo, sin_matricula, created_at, updated_at, updated_by) VALUES (?, ?, ?, ?, ?, ?)')
                    ->execute([$vid, $tipo, str_starts_with((string) ($existente['plate'] ?? ''), 'SM-') ? 1 : 0, $ahora, $ahora, $uid]);
            }
        } catch (Throwable $e) {
            error_log('[gestion_taller] asegurar_vehiculo(existente): ' . $e->getMessage());
        }
        if ($cambios !== []) {
            gtv_actividad_add($pdo, $vid, 'edicion', 'Datos completados desde la lista de espera', $cambios, $uid);
        }
        if ($km > 0 && $km !== (int) ($existente['mileage'] ?? 0)) {
            gtv_km_registrar($pdo, $vid, null, $km, 'manual', $uid);
        }
        $duenio = (int) ($existente['client_id'] ?? 0);

        return ['ok' => true, 'vehicle_id' => $vid, 'existia' => true, 'ajeno' => $duenio !== $clientId,
            'propietario' => $duenio !== $clientId ? gtlev_cliente_nombre($pdo, $duenio) : '', 'plate' => (string) ($existente['plate'] ?? '')];
    }

    $post = [
        'tipo' => $tipo,
        'client_id' => (string) $clientId,
        'plate' => $mat,
        'vin' => $vin,
        'brand' => (string) ($entrada['veh_marca'] ?? ''),
        'model' => (string) ($entrada['veh_modelo'] ?? ''),
        'model_year' => $anio > 0 ? (string) $anio : '',
        'mileage' => $km > 0 ? (string) $km : '',
        'color' => $color,
    ];
    if ($mat === '') {
        $post['sin_matricula'] = '1';
    }
    // gtv_guardar() redirige a la ficha del vehículo: aquí se sigue a la Recepción.
    $previo = $GLOBALS['gtv_sin_redireccion'] ?? null;
    $GLOBALS['gtv_sin_redireccion'] = true;
    try {
        $r = gtv_guardar($pdo, $post, $uid);
    } finally {
        $GLOBALS['gtv_sin_redireccion'] = $previo;
    }
    if (empty($r['ok']) || (int) ($r['vehicle_id'] ?? 0) <= 0) {
        return ['ok' => false, 'error' => 'No se pudo dar de alta el vehículo en Vehículos: ' . (string) ($r['error'] ?? 'error desconocido')];
    }
    $vid = (int) $r['vehicle_id'];
    $plate = (string) ($pdo->query('SELECT plate FROM mod_gt_vehicles WHERE id = ' . $vid)->fetchColumn() ?: $mat);

    return ['ok' => true, 'vehicle_id' => $vid, 'existia' => false, 'ajeno' => false, 'propietario' => '', 'plate' => $plate];
}

/* ─────────────────────────────── Ajustes ─────────────────────────────────── */

function gtlev_ajustes_por_defecto(): array
{
    return [
        'titulo_listado' => 'Lista de espera de vehículos',
        'prioridad_por_defecto' => 'neutra',
        'origen_por_defecto' => 'mostrador',
        'plazo_dias_defecto' => '7',
    ];
}

/** @return array<string,string> */
function gtlev_leer_ajustes(PDO $pdo): array
{
    $valores = gtlev_ajustes_por_defecto();
    try {
        $consulta = $pdo->query('SELECT clave, valor FROM gtlev_ajustes');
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
function gtlev_guardar_ajustes(PDO $pdo, array $entrada): void
{
    $conocidos = gtlev_ajustes_por_defecto();
    if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
        $sentencia = $pdo->prepare(
            'INSERT INTO gtlev_ajustes (clave, valor) VALUES (:clave, :valor)
             ON CONFLICT(clave) DO UPDATE SET valor = excluded.valor'
        );
    } else {
        $sentencia = $pdo->prepare(
            'INSERT INTO gtlev_ajustes (clave, valor) VALUES (:clave, :valor)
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
function gtlev_listar_adjuntos(PDO $pdo, int $entradaId): array
{
    if ($entradaId <= 0) {
        return [];
    }
    try {
        $stmt = $pdo->prepare('SELECT * FROM gtlev_adjuntos WHERE entrada_id = :id ORDER BY id DESC');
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
 * `gtlev_`): no depende de que captación esté instalado.
 */

/** Forma normalizada de un nombre de columna: minúsculas, sin separadores. */
function gtlev_col_norm(string $c): string
{
    return preg_replace('/[^a-z0-9]/', '', strtolower($c)) ?? strtolower($c);
}

/** Clasifica el tipo SQL en una familia lógica. */
function gtlev_col_kind(string $tipo): string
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
function gtlev_clients_schema(PDO $pdo): array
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
function gtlev_clients_col(array $schema, array $candidatas): ?string
{
    $idx = [];
    foreach (array_keys($schema) as $realCol) {
        $idx[gtlev_col_norm($realCol)] = $realCol;
    }
    foreach ($candidatas as $cand) {
        $c = $idx[gtlev_col_norm((string) $cand)] ?? null;
        if ($c !== null) {
            return $c;
        }
    }

    return null;
}

/** Todas las columnas de teléfono de `clients`, en orden de preferencia. */
function gtlev_clients_cols_tel(array $schema): array
{
    $idx = [];
    foreach (array_keys($schema) as $realCol) {
        $idx[gtlev_col_norm($realCol)] = $realCol;
    }
    $out = [];
    foreach (['phone', 'telefono', 'tel', 'mobile', 'movil', 'phone1', 'telefono1', 'phone2', 'telefono2', 'tel2', 'movil2', 'whatsapp'] as $cand) {
        $c = $idx[gtlev_col_norm($cand)] ?? null;
        if ($c !== null && !in_array($c, $out, true)) {
            $out[] = $c;
        }
    }

    return $out;
}

/** Parte un nombre completo español en [nombre, primer apellido, segundo apellido]. */
function gtlev_nombre_partir(string $completo): array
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

/** DNI/NIF/NIE/CIF normalizado para comparar: mayúsculas, sin espacios, guiones, puntos ni barras. */
function gtlev_norm_doc(string $doc): string
{
    return preg_replace('/[\s\-\.\/]+/', '', strtoupper(trim($doc))) ?? '';
}

/** Columnas de documento (DNI/NIF/NIE/CIF…) que existen en `clients`, en orden de preferencia. @return list<string> */
function gtlev_clients_cols_doc(array $schema): array
{
    $out = [];
    foreach (['nif', 'dni', 'nie', 'dni_nie', 'cif', 'nif_cif', 'tax_id', 'documento', 'numero_documento', 'document', 'document_number', 'vat_number', 'fiscal_id', 'identification'] as $cand) {
        $c = gtlev_clients_col($schema, [$cand]);
        if ($c !== null && !in_array($c, $out, true) && gtlev_col_kind((string) ($schema[$c]['tipo'] ?? '')) === 'text') {
            $out[] = $c;
        }
    }

    return $out;
}

/** Condición SQL que descarta los clientes borrados lógicamente (vacía si el esquema no lo tiene). */
function gtlev_clients_sql_vivos(array $schema): string
{
    $conds = [];
    foreach (['deleted_at', 'fecha_baja', 'archived_at'] as $cand) {
        $c = gtlev_clients_col($schema, [$cand]);
        if ($c !== null) {
            $conds[] = $c . ' IS NULL';
        }
    }
    foreach (['is_deleted', 'deleted', 'borrado', 'eliminado', 'is_archived', 'archivado'] as $cand) {
        $c = gtlev_clients_col($schema, [$cand]);
        if ($c !== null && in_array(gtlev_col_kind((string) ($schema[$c]['tipo'] ?? '')), ['int', 'bool'], true)) {
            $conds[] = '(' . $c . ' IS NULL OR ' . $c . ' = 0)';
        }
    }

    return $conds === [] ? '' : ' AND ' . implode(' AND ', array_unique($conds));
}

/**
 * Busca un cliente existente (no borrado) para no duplicarlo. Prioridad: DNI/NIF
 * (normalizado) > teléfono (solo dígitos, 9 últimos) > email.
 *
 * @return array{id:int,fila:array,por:string}|null  `por`: dni | telefono | email
 */
function gtlev_cliente_existente(PDO $pdo, array $schema, string $telefono, string $email, string $nif = ''): ?array
{
    $vivos = gtlev_clients_sql_vivos($schema);
    $primera = static function (string $sql, array $params) use ($pdo): ?array {
        try {
            $stmt = $pdo->prepare($sql . ' ORDER BY id ASC LIMIT 1');
            $stmt->execute($params);
            $fila = $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            return null;
        }

        return is_array($fila) && (int) ($fila['id'] ?? 0) > 0 ? $fila : null;
    };

    // 1 · DNI / NIF / NIE / CIF normalizado.
    $doc = gtlev_norm_doc($nif);
    if (strlen($doc) >= 5) {
        foreach (gtlev_clients_cols_doc($schema) as $col) {
            $expr = "REPLACE(REPLACE(REPLACE(REPLACE(UPPER(COALESCE({$col}, '')), ' ', ''), '-', ''), '.', ''), '/', '')";
            $fila = $primera("SELECT * FROM clients WHERE {$expr} = ?" . $vivos, [$doc]);
            if ($fila !== null) {
                return ['id' => (int) $fila['id'], 'fila' => $fila, 'por' => 'dni'];
            }
        }
    }

    // 2 · Teléfono: solo dígitos y comparando los 9 últimos (robusto ante prefijos y espacios).
    $telNorm = preg_replace('/\D+/', '', $telefono) ?? '';
    if (strlen($telNorm) >= 6) {
        $cola = substr($telNorm, -9);
        foreach (gtlev_clients_cols_tel($schema) as $col) {
            $expr = "REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(COALESCE({$col}, ''), ' ', ''), '-', ''), '.', ''), '(', ''), ')', ''), '+', '')";
            $fila = $primera("SELECT * FROM clients WHERE {$expr} LIKE ?" . $vivos, ['%' . $cola]);
            if ($fila !== null) {
                return ['id' => (int) $fila['id'], 'fila' => $fila, 'por' => 'telefono'];
            }
        }
    }

    // 3 · Email exacto (sin mayúsculas).
    $emailNorm = gtlev_norm_email($email);
    if ($emailNorm !== '') {
        $colEmail = gtlev_clients_col($schema, ['email', 'correo', 'mail', 'email1', 'correo_electronico']);
        if ($colEmail !== null) {
            $fila = $primera("SELECT * FROM clients WHERE LOWER({$colEmail}) = ?" . $vivos, [$emailNorm]);
            if ($fila !== null) {
                return ['id' => (int) $fila['id'], 'fila' => $fila, 'por' => 'email'];
            }
        }
    }

    return null;
}

/**
 * «Convertir a cliente»: vincula la entrada a un cliente del CRM. Si ya estaba
 * vinculada, lo reutiliza; si existe uno con el mismo DNI, teléfono o email, lo
 * reutiliza (sin duplicar); si no, lo crea con el esquema real de `clients`.
 *
 * @return array{ok:bool, error?:string, client_id?:int, nombre?:string, existia?:bool, por?:string, message?:string}
 */
function gtlev_asegurar_cliente(PDO $pdo, array $entrada): array
{
    $id = (int) ($entrada['id'] ?? 0);
    $schema = gtlev_clients_schema($pdo);
    if ($schema === []) {
        return ['ok' => false, 'error' => 'No se ha podido leer la tabla de Clientes del CRM (¿existe «clients»?).'];
    }
    $ahora = gtlev_now();

    // Ya vinculada a un cliente que sigue existiendo: no se duplica.
    $vinculado = (int) ($entrada['cliente_id'] ?? 0);
    if ($vinculado > 0) {
        try {
            $st = $pdo->prepare('SELECT * FROM clients WHERE id = ? LIMIT 1');
            $st->execute([$vinculado]);
            $fila = $st->fetch(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            $fila = false;
        }
        if (is_array($fila)) {
            $nombre = gtlev_cliente_nombre_fila($fila);

            return ['ok' => true, 'client_id' => $vinculado, 'nombre' => $nombre, 'existia' => true, 'por' => 'vinculado',
                'message' => 'Esta entrada ya estaba convertida en el cliente «' . $nombre . '».'];
        }
    }

    $nombre = trim((string) ($entrada['cli_nombre'] ?? ''));
    if ($nombre === '') {
        return ['ok' => false, 'error' => 'Falta el nombre del posible cliente.'];
    }

    $existente = gtlev_cliente_existente($pdo, $schema, (string) ($entrada['cli_telefono'] ?? ''), (string) ($entrada['cli_email'] ?? ''), (string) ($entrada['cli_nif'] ?? ''));
    if ($existente !== null) {
        $clienteId = $existente['id'];
        try {
            $pdo->prepare('UPDATE gtlev_entradas SET cliente_id = :cid, cliente_creado_at = :ahora, updated_at = :ahora_upd WHERE id = :id')
                ->execute([':cid' => $clienteId, ':ahora' => $ahora, ':ahora_upd' => $ahora, ':id' => $id]);
        } catch (Throwable $e) {
            error_log('[gestion_taller] asegurar_cliente(link): ' . $e->getMessage());

            return ['ok' => false, 'error' => 'No se pudo vincular la entrada con el cliente existente.'];
        }
        $nombreExistente = gtlev_cliente_nombre_fila($existente['fila']);
        $nombreExistente = $nombreExistente !== '' ? $nombreExistente : ('#' . $clienteId);
        $porTxt = ['dni' => 'mismo DNI/NIF', 'telefono' => 'mismo teléfono', 'email' => 'mismo email'][$existente['por']] ?? 'mismo contacto';

        return ['ok' => true, 'client_id' => $clienteId, 'nombre' => $nombreExistente, 'existia' => true, 'por' => $existente['por'],
            'message' => 'Ya existía: se usa el cliente «' . $nombreExistente . '» (' . $porTxt . ').'];
    }

    // Alta nueva adaptada al esquema real.
    $construida = gtlev_clients_fila_construir($schema, [
        'nombre' => $nombre,
        'apellidos' => (string) ($entrada['cli_apellidos'] ?? ''),
        'telefono' => (string) ($entrada['cli_telefono'] ?? ''),
        'email' => (string) ($entrada['cli_email'] ?? ''),
        'nif' => (string) ($entrada['cli_nif'] ?? ''),
        'direccion' => (string) ($entrada['cli_direccion'] ?? ''),
        'notas' => 'Alta desde Lista de espera de vehículos · entrada #' . $id
            . ((string) ($entrada['veh_matricula'] ?? '') !== '' ? ' (' . (string) $entrada['veh_matricula'] . ')' : ''),
    ], [
        'user_id' => (int) ($GLOBALS['current_user_id'] ?? 0),
        'user_name' => trim((string) ($GLOBALS['current_user']['name'] ?? '')),
        'ahora' => $ahora,
        'tipo' => 'Cliente de taller',
        'origen' => 'Lista de espera de vehículos',
    ]);
    $datos = $construida['datos'];
    $colNombre = gtlev_clients_col($schema, ['name', 'nombre', 'razon_social', 'full_name', 'nombre_completo', 'cliente', 'titulo']);
    if ($colNombre === null || !isset($datos[$colNombre])) {
        return ['ok' => false, 'error' => 'La tabla de Clientes no tiene una columna de nombre reconocible. Columnas: ' . implode(', ', array_keys($schema)) . '.'];
    }
    try {
        $campos = array_keys($datos);
        $pdo->prepare('INSERT INTO clients (' . implode(', ', $campos) . ') VALUES (' . implode(', ', array_fill(0, count($campos), '?')) . ')')
            ->execute(array_values($datos));
        $clienteId = (int) $pdo->lastInsertId();
    } catch (Throwable $e) {
        error_log('[gestion_taller] asegurar_cliente(insert): ' . $e->getMessage());

        return ['ok' => false, 'error' => 'La base de datos rechazó el alta del cliente: ' . $e->getMessage()];
    }
    if ($clienteId <= 0) {
        return ['ok' => false, 'error' => 'El cliente no se ha creado: la base de datos no devolvió un identificador.'];
    }
    try {
        // La entrada conserva su estado y su sitio en la lista: solo queda vinculada.
        $pdo->prepare('UPDATE gtlev_entradas SET cliente_id = :cid, cliente_creado_at = :ahora, updated_at = :ahora_upd WHERE id = :id')
            ->execute([':cid' => $clienteId, ':ahora' => $ahora, ':ahora_upd' => $ahora, ':id' => $id]);
    } catch (Throwable $e) {
        error_log('[gestion_taller] asegurar_cliente(vinculo): ' . $e->getMessage());
    }
    $nombreNuevo = trim($nombre . ' ' . (string) ($entrada['cli_apellidos'] ?? ''));

    return ['ok' => true, 'client_id' => $clienteId, 'nombre' => $nombreNuevo, 'existia' => false, 'por' => 'nuevo',
        'message' => 'Cliente «' . $nombreNuevo . '» creado en el CRM y vinculado a la entrada.'];
}

/** Nombre visible de un cliente del CRM por id ('' si no existe). */
function gtlev_cliente_nombre(PDO $pdo, int $id): string
{
    if ($id <= 0) {
        return '';
    }
    try {
        $st = $pdo->prepare('SELECT * FROM clients WHERE id = ? LIMIT 1');
        $st->execute([$id]);
        $fila = $st->fetch(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        return '';
    }

    return is_array($fila) ? gtlev_cliente_nombre_fila($fila) : '';
}

/**
 * Construye la fila a insertar en `clients` para el esquema recibido. Función
 * pura (no toca la BD).
 *
 * @return array{datos:array<string,mixed>, motivos:array<string,string>}
 */
function gtlev_clients_fila_construir(array $schema, array $v, array $ctx = []): array
{
    $ahora = (string) ($ctx['ahora'] ?? gtlev_now());
    $hoy = substr($ahora, 0, 10);
    $uid = (int) ($ctx['user_id'] ?? 0);
    $uname = trim((string) ($ctx['user_name'] ?? ''));
    $tipo = (string) ($ctx['tipo'] ?? '');
    $origen = (string) ($ctx['origen'] ?? '');

    $datos = [];
    $motivos = [];

    $idx = [];
    foreach (array_keys($schema) as $realCol) {
        $idx[gtlev_col_norm($realCol)] = $realCol;
    }
    $real = static fn (string $cand): ?string => $idx[gtlev_col_norm($cand)] ?? null;

    $escribible = static function (string $c) use ($schema): bool {
        $m = $schema[$c] ?? null;
        if (!$m) {
            return false;
        }
        if (!empty($m['auto'])) {
            return false;
        }
        if (!empty($m['pk']) && gtlev_col_kind((string) $m['tipo']) === 'int') {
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
            [$nombrePila, $ap1, $ap2] = gtlev_nombre_partir($nombreCompleto);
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
        $k = gtlev_col_kind((string) $m['tipo']);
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
            $k = gtlev_col_kind((string) $m['tipo']);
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
            $k = gtlev_col_kind((string) $m['tipo']);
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
        $k = gtlev_col_kind((string) $m['tipo']);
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
        $k = gtlev_col_kind((string) $m['tipo']);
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
        $k = gtlev_col_kind((string) $m['tipo']);

        return ($k === 'bool' || $k === 'int' || $k === 'float') ? 0 : null;
    }, 'sin borrar', true);

    // 8 · Fechas.
    $fecha = static function (array $m) use ($ahora, $hoy) {
        $k = gtlev_col_kind((string) $m['tipo']);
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
        $k = gtlev_col_kind((string) $m['tipo']);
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

/** URL de la ficha de un cliente del CRM (barra de direcciones; `router.php` para htmx). */
function gtlev_cliente_url(int $id, string $base = 'admin.php'): string
{
    return $base . '?view=clientes&modo=detalle&id=' . $id . '&tab=vista_general';
}

/** Nombre visible de una fila de `clients` (una columna o nombre+apellidos). */
function gtlev_cliente_nombre_fila(array $fila): string
{
    $idx = [];
    foreach (array_keys($fila) as $col) {
        $idx[gtlev_col_norm((string) $col)] = $col;
    }
    $val = static function (array $cands) use ($idx, $fila): string {
        foreach ($cands as $cand) {
            $c = $idx[gtlev_col_norm((string) $cand)] ?? null;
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
