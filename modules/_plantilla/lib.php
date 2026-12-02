<?php
/**
 * Capa de datos y vocabulario del modulo de plantilla.
 *
 * REGLA QUE ESTE FICHERO DEMUESTRA: la vista no consulta la base de datos ni
 * decide el vocabulario. La vista compone; `lib.php` lee, escribe y normaliza.
 * Cuando la vista tiene la consulta dentro, cada superficie nueva copia la
 * consulta y las dos divergen en la primera correccion.
 *
 * Todas las funciones llevan el prefijo del modulo (`plt_`). El core carga
 * `helpers.php` y este fichero en el MISMO espacio global: un nombre sin
 * prefijo choca con el de otro modulo y gana el que se cargue primero, sin
 * ningun error.
 */

declare(strict_types=1);

/**
 * Vocabulario de la entidad. Vive aqui, no repartido por las vistas: el
 * listado, el formulario y la accion tienen que estar de acuerdo sobre que
 * categorias existen, y una lista blanca compartida es lo que lo garantiza.
 *
 * @return array<string, string>
 */
function plt_categorias(): array
{
    return [
        'general' => 'General',
        'mantenimiento' => 'Mantenimiento',
        'diagnostico' => 'Diagnostico',
        'urgente' => 'Urgencia',
    ];
}

/**
 * Tono semantico de la insignia de categoria.
 *
 * Devuelve un TONO (`ui_badge_classes()` lo traduce), nunca una clase de
 * color: el dominio decide que significa cada categoria y la primitiva decide
 * como se pinta. Escribir aqui `bg-amber-100` seria devolver la piel al
 * dominio.
 *
 * @return array<string, string>
 */
function plt_categoria_tonos(): array
{
    return [
        'general' => 'neutral',
        'mantenimiento' => 'info',
        'diagnostico' => 'special',
        'urgente' => 'warning',
    ];
}

/** Ordenes admitidos por el listado: etiqueta visible => columna y direccion. */
function plt_ordenes(): array
{
    return [
        'nombre_asc' => ['label' => 'Nombre', 'sql' => 'nombre ASC'],
        'codigo_asc' => ['label' => 'Codigo', 'sql' => 'codigo ASC'],
        'precio_desc' => ['label' => 'Precio mayor', 'sql' => 'precio_cents DESC, nombre ASC'],
    ];
}

/** Etiquetas de los ordenes, en la forma que espera `ListSort`. */
function plt_orden_opciones(): array
{
    $opciones = [];
    foreach (plt_ordenes() as $clave => $definicion) {
        $opciones[$clave] = (string) $definicion['label'];
    }

    return $opciones;
}

/**
 * Navegacion entre las superficies del modulo.
 *
 * La barra de seccion se dibuja con esta lista en `views/partials/section_nav.php`.
 * Anadir una vista al manifiesto y no anadirla aqui deja una superficie
 * inalcanzable desde la interfaz: son dos declaraciones distintas a proposito
 * -el manifiesto declara PERMISO y RUTA, esta lista declara PRESENCIA-.
 *
 * @return list<array{view:string,label:string}>
 */
function plt_navegacion(): array
{
    return [
        ['view' => 'plantilla_servicios', 'label' => 'Servicios'],
        ['view' => 'plantilla_ajustes', 'label' => 'Ajustes'],
    ];
}

/** Tamanos de pagina admitidos por el listado. */
function plt_tamanos_pagina(): array
{
    return [10, 25, 50];
}

/**
 * Normaliza el tamano de pagina pedido por la URL.
 *
 * CoreList v2 valida el estado contra el contrato y LANZA si el tamano no
 * pertenece a la lista declarada. Normalizar aqui es lo que evita que
 * `?per_page=999` tumbe la vista con una excepcion en vez de mostrar la
 * primera pagina.
 */
function plt_tamano_pagina(string $parametro): int
{
    $permitidos = plt_tamanos_pagina();
    $pedido = (int) ($_GET[$parametro] ?? 0);

    return in_array($pedido, $permitidos, true) ? $pedido : $permitidos[0];
}

/** Precio en euros, formateado para lectura humana. */
function plt_precio(int $centimos): string
{
    return number_format($centimos / 100, 2, ',', '.') . ' EUR';
}

/**
 * Pagina del listado, ya filtrada, ordenada y contada.
 *
 * Todo el filtrado ocurre en SQL con sentencias preparadas. El orden NO se
 * interpola desde la peticion: se resuelve contra la lista blanca de
 * `plt_ordenes()`, porque `ORDER BY` no admite parametro enlazado y concatenar
 * ahi el valor crudo de `$_GET` es una inyeccion.
 *
 * @return array{rows: list<array<string, mixed>>, total: int, page: int}
 */
function plt_listar_servicios(
    PDO $pdo,
    string $busqueda,
    string $categoria,
    string $actividad,
    string $orden,
    int $pagina,
    int $porPagina
): array {
    $ordenes = plt_ordenes();
    $ordenSql = (string) ($ordenes[$orden]['sql'] ?? $ordenes['nombre_asc']['sql']);

    $where = ['1=1'];
    $parametros = [];

    if ($busqueda !== '') {
        $where[] = '(nombre LIKE :q OR codigo LIKE :q)';
        $parametros[':q'] = '%' . $busqueda . '%';
    }
    if (array_key_exists($categoria, plt_categorias())) {
        $where[] = 'categoria = :categoria';
        $parametros[':categoria'] = $categoria;
    }
    if ($actividad === '0' || $actividad === '1') {
        $where[] = 'activo = :activo';
        $parametros[':activo'] = (int) $actividad;
    }
    $condiciones = implode(' AND ', $where);

    $conteo = $pdo->prepare("SELECT COUNT(*) FROM plt_servicios WHERE {$condiciones}");
    $conteo->execute($parametros);
    $total = (int) $conteo->fetchColumn();

    $porPagina = max(1, $porPagina);
    $ultimaPagina = max(1, (int) ceil($total / $porPagina));
    $pagina = min(max(1, $pagina), $ultimaPagina);
    $desplazamiento = ($pagina - 1) * $porPagina;

    $consulta = $pdo->prepare(
        "SELECT id, codigo, nombre, categoria, precio_cents, duracion_min, activo, notas
           FROM plt_servicios
          WHERE {$condiciones}
       ORDER BY {$ordenSql}
          LIMIT {$porPagina} OFFSET {$desplazamiento}"
    );
    $consulta->execute($parametros);
    $filas = $consulta->fetchAll(PDO::FETCH_ASSOC) ?: [];

    return ['rows' => plt_preparar_filas($filas), 'total' => $total, 'page' => $pagina];
}

/**
 * Anade a cada fila los campos YA FORMATEADOS que pinta el listado.
 *
 * Lo hace el dominio, no la columna: `ListColumn::text()` lee un campo y lo
 * escapa, y meter ahi un `sprintf` obligaria a escribir un renderizador por
 * columna. Con la fila preparada, las columnas se declaran de una linea.
 *
 * @param list<array<string, mixed>> $filas
 * @return list<array<string, mixed>>
 */
function plt_preparar_filas(array $filas): array
{
    $categorias = plt_categorias();
    $tonos = plt_categoria_tonos();

    return array_map(static function (array $fila) use ($categorias, $tonos): array {
        $categoria = (string) ($fila['categoria'] ?? 'general');
        $fila['categoria_label'] = $categorias[$categoria] ?? $categoria;
        $fila['categoria_tono'] = $tonos[$categoria] ?? 'neutral';
        $fila['precio_label'] = plt_precio((int) ($fila['precio_cents'] ?? 0));
        $fila['duracion_label'] = (int) ($fila['duracion_min'] ?? 0) . ' min';
        $fila['estado_label'] = !empty($fila['activo']) ? 'Activo' : 'Inactivo';
        $fila['estado_tono'] = !empty($fila['activo']) ? 'success' : 'neutral';

        return $fila;
    }, $filas);
}

/** Una fila por id, o `null`. */
function plt_obtener_servicio(PDO $pdo, int $id): ?array
{
    if ($id <= 0) {
        return null;
    }
    $consulta = $pdo->prepare('SELECT * FROM plt_servicios WHERE id = :id LIMIT 1');
    $consulta->execute([':id' => $id]);
    $fila = $consulta->fetch(PDO::FETCH_ASSOC);

    return is_array($fila) ? $fila : null;
}

/**
 * Normaliza y valida la entrada del formulario.
 *
 * Devuelve el registro saneado o el primer error. Lo comparten el alta y la
 * edicion: si cada accion valida por su cuenta, la edicion acaba aceptando lo
 * que el alta rechaza.
 *
 * @param array<string, mixed> $entrada
 * @return array{ok: bool, error: string, data: array<string, mixed>}
 */
function plt_validar_servicio(array $entrada): array
{
    $codigo = strtoupper(trim((string) ($entrada['codigo'] ?? '')));
    $nombre = trim((string) ($entrada['nombre'] ?? ''));
    $categoria = strtolower(trim((string) ($entrada['categoria'] ?? 'general')));
    $precio = (float) str_replace(',', '.', (string) ($entrada['precio'] ?? '0'));
    $duracion = (int) ($entrada['duracion_min'] ?? 30);
    $notas = trim((string) ($entrada['notas'] ?? ''));

    if ($codigo === '' || !preg_match('/^[A-Z0-9_-]{2,32}$/', $codigo)) {
        return ['ok' => false, 'error' => 'El codigo admite de 2 a 32 caracteres: letras, digitos, guion y guion bajo.', 'data' => []];
    }
    if ($nombre === '' || mb_strlen($nombre) > 160) {
        return ['ok' => false, 'error' => 'El nombre es obligatorio y no puede pasar de 160 caracteres.', 'data' => []];
    }
    if (!array_key_exists($categoria, plt_categorias())) {
        return ['ok' => false, 'error' => 'La categoria no pertenece al catalogo del modulo.', 'data' => []];
    }
    if ($precio < 0 || $precio > 99999) {
        return ['ok' => false, 'error' => 'El precio tiene que estar entre 0 y 99.999 euros.', 'data' => []];
    }

    return [
        'ok' => true,
        'error' => '',
        'data' => [
            'codigo' => $codigo,
            'nombre' => $nombre,
            'categoria' => $categoria,
            'precio_cents' => (int) round($precio * 100),
            'duracion_min' => max(5, min(480, $duracion)),
            'activo' => !empty($entrada['activo']) ? 1 : 0,
            'notas' => $notas !== '' ? $notas : null,
        ],
    ];
}

/** Ajustes del modulo, con sus valores por defecto. */
function plt_ajustes_por_defecto(): array
{
    return [
        'titulo_listado' => 'Catalogo de servicios',
        'categoria_por_defecto' => 'general',
        'mostrar_inactivos' => '1',
    ];
}

/** @return array<string, string> */
function plt_leer_ajustes(PDO $pdo): array
{
    $valores = plt_ajustes_por_defecto();
    $consulta = $pdo->query('SELECT clave, valor FROM plt_ajustes');
    foreach ($consulta !== false ? $consulta->fetchAll(PDO::FETCH_ASSOC) : [] as $fila) {
        $clave = (string) ($fila['clave'] ?? '');
        if (array_key_exists($clave, $valores)) {
            $valores[$clave] = (string) ($fila['valor'] ?? '');
        }
    }

    return $valores;
}

/**
 * Escribe los ajustes conocidos. Una clave que no este en el mapa por defecto
 * se ignora: el formulario no puede inventar ajustes.
 *
 * @param array<string, mixed> $entrada
 */
function plt_guardar_ajustes(PDO $pdo, array $entrada): void
{
    $conocidos = plt_ajustes_por_defecto();
    $sentencia = $pdo->prepare(
        'INSERT INTO plt_ajustes (clave, valor) VALUES (:clave, :valor)
         ON CONFLICT(clave) DO UPDATE SET valor = excluded.valor'
    );
    if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'sqlite') {
        $sentencia = $pdo->prepare(
            'INSERT INTO plt_ajustes (clave, valor) VALUES (:clave, :valor)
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
