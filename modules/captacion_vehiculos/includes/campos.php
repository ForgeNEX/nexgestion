<?php
/**
 * CAPTACIÓN DE VEHÍCULOS · Motor de campos y bloques configurables.
 *
 * Fuente única de verdad del formulario (form.php), de la ficha (ficha.php) y
 * del editor de configuración (config.php):
 *  - cv_campos_sistema(): definición MAESTRA de los campos de sistema (uno por
 *    columna de negocio de cv_captaciones), con su bloque, tipo, lista de
 *    opciones, obligatoriedad, condición de visibilidad y flags de tabla,
 *    filtro y exportación;
 *  - cv_campos_sync(): siembra idempotente en cv_campos (nunca pisa lo que el
 *    administrador haya renombrado, reordenado u ocultado);
 *  - lectura fusionada (cv_campos, cv_campo, cv_campos_bloque, …);
 *  - render de formulario y de ficha (todo devuelve HTML string, nunca echo);
 *  - valores de los campos personalizados (cv_valores) con auditoría.
 *
 * Reglas: SQL portable (helpers cv_sql_*), timestamps con cv_now(), escapado
 * con s() en TODO el HTML y JSON en atributos vía s(json_encode(...)).
 */

require_once __DIR__ . '/dominio.php';
// El render usa los componentes de ui.php (cv_label, cv_input_cls,
// cv_field_error, cv_color_classes). ui.php ya carga dominio.php y no depende
// de este fichero, así que no hay ciclo.
require_once __DIR__ . '/ui.php';

// ═══════════════════════════════════════════════════════════════════════════
// DEFINICIÓN MAESTRA DE LOS CAMPOS DE SISTEMA
// ═══════════════════════════════════════════════════════════════════════════

/**
 * Todos los campos de sistema, en el orden de los bloques A-K del pedido.
 * Formato de la definición compacta: clave => [bloque, etiqueta, tipo, extras].
 * Se normaliza a la estructura completa (con orden 10, 20, 30… por bloque).
 *
 * No se describen aquí las columnas técnicas (id, *_norm, matricula_fuzzy,
 * created_at, created_by, updated_at, updated_by, deleted_at, archivado_*, estado_previo,
 * mantener_activa_veces, aviso_archivo_en, liberado_en, reactivada_*,
 * comercial_anterior_id, inventario_vehiculo_id, volcado_*, ultima_actividad,
 * ultimo_contacto_*), ni las cachés/acompañantes que rellena el propio motor
 * (comercial_nombre, asignado_en, captura_nombre, informe_dgt_nombre,
 * acuerdo_nombre). El margen estimado no es columna: se calcula con cv_margen().
 */
function cv_campos_sistema(): array {
    static $cache = null;
    if ($cache !== null) return $cache;

    $raw = [
        // ── Bloque A · Origen del anuncio ─────────────────────────────────
        'plataforma'        => ['origen', 'Plataforma de origen', 'select', ['lista' => 'plataforma', 'en_tabla' => 1, 'filtrable' => 1, 'ayuda' => 'Dónde se encontró el anuncio.']],
        'anuncio_url'       => ['origen', 'Enlace del anuncio', 'url', ['ayuda' => 'Pega la dirección completa del anuncio original.']],
        'fecha_deteccion'   => ['origen', 'Fecha de detección', 'fecha', ['en_tabla' => 1, 'filtrable' => 1]],
        'precio_anunciado'  => ['origen', 'Precio anunciado', 'moneda', []],
        'captura_path'      => ['origen', 'Captura del anuncio', 'imagen', ['ayuda' => 'Pantallazo del anuncio por si lo retiran.']],
        // Campos del snapshot del anuncio (importador scrapper, v1.5.0). Van
        // DESPUÉS de los existentes del bloque para no alterar órdenes ya
        // sembrados. anuncio_estado/visto_en/retirado_en/actualizado_en NO son
        // campos de formulario: los gestiona el motor de importación.
        'anuncio_portal_id' => ['origen', 'ID del anuncio', 'texto', ['filtrable' => 1, 'ayuda' => 'Identificador del anuncio en el portal (clave de sincronización del scrapper).']],
        'anuncio_titulo'    => ['origen', 'Título del anuncio', 'texto', []],
        'anuncio_publicado_en' => ['origen', 'Fecha de publicación del anuncio', 'fecha', []],
        'scrap_extraido_en' => ['origen', 'Fecha de extracción (scrapper)', 'fecha', []],
        'anuncio_precio_anterior' => ['origen', 'Precio anterior del anuncio', 'moneda', ['ayuda' => 'Para detectar bajadas de precio.']],
        'anuncio_num_fotos' => ['origen', 'Nº de fotos del anuncio', 'numero', []],
        'anuncio_descripcion' => ['origen', 'Descripción del anuncio', 'texto_largo', []],
        'anuncio_sospechoso' => ['origen', 'Anuncio sospechoso', 'si_no', ['ayuda' => 'Marcado por el filtro anti-profesionales del scrapper.']],
        'anuncio_sospecha_motivo' => ['origen', 'Motivo de sospecha', 'texto', []],

        // ── Bloque B · Ubicación del vehículo ─────────────────────────────
        'provincia'         => ['ubicacion', 'Provincia', 'texto', ['filtrable' => 1]],
        'poblacion'         => ['ubicacion', 'Población', 'texto', []],
        'direccion'         => ['ubicacion', 'Dirección', 'texto', []],
        'codigo_postal'     => ['ubicacion', 'Código postal', 'texto', []],
        'ubicacion_url'     => ['ubicacion', 'Enlace de Google Maps', 'url', ['ayuda' => 'Para llegar sin llamar a preguntar.']],
        'distancia_km'      => ['ubicacion', 'Distancia (km)', 'decimal', ['ayuda' => 'Kilómetros desde el concesionario.']],
        'acceso_notas'      => ['ubicacion', 'Notas de acceso', 'texto_largo', ['ayuda' => 'Garaje, horario de portal, dónde aparcar…']],

        // ── Bloque C · Propietario ────────────────────────────────────────
        'prop_nombre'       => ['propietario', 'Nombre del propietario', 'texto', ['obligatorio' => 1]],
        'prop_tel1'         => ['propietario', 'Teléfono principal', 'telefono', ['obligatorio' => 1, 'protegido' => 1, 'ayuda' => 'Es la clave de la detección de duplicados: escríbelo completo.']],
        'prop_tel2'         => ['propietario', 'Teléfono secundario', 'telefono', []],
        'prop_email'        => ['propietario', 'Email', 'email', []],
        'prop_nif'          => ['propietario', 'NIF / CIF', 'texto', []],
        'prop_tipo'         => ['propietario', 'Tipo de propietario', 'select', ['lista' => 'tipo_propietario']],
        'prop_direccion_fiscal' => ['propietario', 'Dirección fiscal', 'texto', []],
        'cliente_id'        => ['propietario', 'Cliente del CRM', 'relacion', ['relacion' => 'clients', 'ayuda' => 'Vincula la captación con la ficha de Clientes.']],
        'contacto_preferido'=> ['propietario', 'Vía de contacto preferida', 'select', ['lista' => 'contacto_preferido']],
        'horario_contacto'  => ['propietario', 'Horario de contacto', 'texto', ['ayuda' => 'Cuándo se le puede llamar.']],
        'prop_idioma'       => ['propietario', 'Idioma', 'select', ['lista' => 'idioma']],
        'prop_whatsapp'     => ['propietario', 'WhatsApp disponible', 'si_no', []],
        'prop_observaciones'=> ['propietario', 'Observaciones del propietario', 'texto_largo', []],

        // ── Bloque D · Identificación del vehículo ────────────────────────
        'matricula'         => ['identificacion', 'Matrícula', 'texto', ['protegido' => 1, 'en_tabla' => 1, 'ayuda' => 'Sin espacios ni guiones; da igual mayúsculas o minúsculas. Se puede completar después: para pasar el vehículo a inventario sí es imprescindible.']],
        'vin'               => ['identificacion', 'Bastidor (VIN)', 'texto', []],
        'marca'             => ['identificacion', 'Marca', 'texto', ['en_tabla' => 1, 'filtrable' => 1]],
        'modelo'            => ['identificacion', 'Modelo', 'texto', ['en_tabla' => 1]],
        'version'           => ['identificacion', 'Versión / acabado', 'texto', []],
        'anio'              => ['identificacion', 'Año', 'numero', ['en_tabla' => 1]],
        'fecha_matriculacion' => ['identificacion', 'Fecha de matriculación', 'fecha', []],
        'km'                => ['identificacion', 'Kilómetros', 'numero', ['en_tabla' => 1]],
        'combustible'       => ['identificacion', 'Combustible', 'select', ['lista' => 'combustible']],
        'cambio'            => ['identificacion', 'Cambio', 'select', ['lista' => 'cambio']],
        'potencia_cv'       => ['identificacion', 'Potencia (CV)', 'numero', []],
        'cilindrada'        => ['identificacion', 'Cilindrada (cc)', 'numero', []],
        'puertas'           => ['identificacion', 'Puertas', 'numero', []],
        'color'             => ['identificacion', 'Color', 'texto', []],
        'etiqueta_dgt'      => ['identificacion', 'Etiqueta DGT', 'select', ['lista' => 'etiqueta_dgt']],

        // ── Bloque E · Situación legal y administrativa ───────────────────
        'itv_vigente'       => ['legal', 'ITV en vigor', 'si_no', []],
        'itv_caducidad'     => ['legal', 'Caducidad de la ITV', 'fecha', []],
        'tiene_cargas'      => ['legal', 'Tiene cargas o reservas de dominio', 'si_no', []],
        'cargas_importe'    => ['legal', 'Importe de las cargas', 'moneda', ['condicion' => ['campo' => 'tiene_cargas', 'igual' => '1']]],
        'cargas_entidad'    => ['legal', 'Entidad financiera', 'texto', ['condicion' => ['campo' => 'tiene_cargas', 'igual' => '1']]],
        'embargos'          => ['legal', 'Embargos', 'si_no', []],
        'num_propietarios'  => ['legal', 'Número de propietarios', 'numero', []],
        'impuesto_al_dia'   => ['legal', 'Impuesto de circulación al día', 'si_no', []],
        'uso_anterior'      => ['legal', 'Uso anterior', 'select', ['lista' => 'uso_anterior']],
        'siniestros'        => ['legal', 'Siniestros declarados', 'si_no', []],
        'siniestros_desc'   => ['legal', 'Detalle de los siniestros', 'texto_largo', ['condicion' => ['campo' => 'siniestros', 'igual' => '1']]],
        'informe_dgt'       => ['legal', 'Informe de la DGT solicitado', 'si_no', []],
        'informe_dgt_path'  => ['legal', 'Informe de la DGT', 'archivo', ['condicion' => ['campo' => 'informe_dgt', 'igual' => '1']]],

        // ── Bloque G · Equipamiento y extras ──────────────────────────────
        'num_llaves'        => ['equipamiento', 'Número de llaves', 'select', ['lista' => 'num_llaves']],
        'mando_adicional'   => ['equipamiento', 'Mando adicional', 'si_no', []],
        'manuales'          => ['equipamiento', 'Manuales del vehículo', 'si_no', []],
        'rueda_repuesto'    => ['equipamiento', 'Rueda de repuesto', 'select', ['lista' => 'rueda_repuesto']],
        'gato_herramientas' => ['equipamiento', 'Gato y herramientas', 'si_no', []],
        'alfombrillas'      => ['equipamiento', 'Alfombrillas', 'si_no', []],
        'chaleco_triangulos'=> ['equipamiento', 'Chaleco y triángulos', 'si_no', []],
        'extras'            => ['equipamiento', 'Extras y equipamiento', 'texto_largo', ['ayuda' => 'Navegador, techo, llantas, cámara… uno por línea.']],

        // ── Bloque H · Estado físico y mecánico ───────────────────────────
        'estado_carroceria' => ['condicion', 'Estado de la carrocería', 'select', ['lista' => 'estado_general']],
        'danos_desc'        => ['condicion', 'Daños detectados', 'texto_largo', []],
        'estado_pintura'    => ['condicion', 'Estado de la pintura', 'select', ['lista' => 'estado_pintura']],
        'estado_tapiceria'  => ['condicion', 'Estado de la tapicería', 'select', ['lista' => 'estado_general']],
        'estado_neumaticos' => ['condicion', 'Estado de los neumáticos', 'select', ['lista' => 'estado_neumaticos']],
        'correa_cambiada'   => ['condicion', 'Correa de distribución cambiada', 'si_no', []],
        'correa_km'         => ['condicion', 'Km del cambio de correa', 'numero', ['condicion' => ['campo' => 'correa_cambiada', 'igual' => '1']]],
        'testigos'          => ['condicion', 'Testigos encendidos', 'si_no', []],
        'testigos_desc'     => ['condicion', 'Qué testigos', 'texto_largo', ['condicion' => ['campo' => 'testigos', 'igual' => '1']]],
        'arranca_ok'        => ['condicion', 'Arranca y circula correctamente', 'si_no', []],
        'averias'           => ['condicion', 'Averías conocidas', 'texto_largo', []],
        'obs_mecanicas'     => ['condicion', 'Observaciones mecánicas', 'texto_largo', []],

        // ── Bloque I · Valoración económica ───────────────────────────────
        'precio_pedido'     => ['valoracion', 'Precio pedido', 'moneda', ['en_tabla' => 1, 'ayuda' => 'Lo que pide el propietario.']],
        'valoracion_interna'=> ['valoracion', 'Valoración interna', 'moneda', ['ayuda' => 'Lo que estamos dispuestos a pagar.']],
        'precio_mercado'    => ['valoracion', 'Precio de mercado', 'moneda', []],
        'coste_reacond'     => ['valoracion', 'Coste de reacondicionado', 'moneda', []],
        'precio_venta_estimado' => ['valoracion', 'Precio de venta estimado', 'moneda', []],
        'precio_final'      => ['valoracion', 'Precio final acordado', 'moneda', ['en_tabla' => 1]],
        'forma_pago'        => ['valoracion', 'Forma de pago', 'select', ['lista' => 'forma_pago']],
        'oferta_importe'    => ['valoracion', 'Oferta realizada (€)', 'moneda', ['ayuda' => 'Oferta hecha al propietario.']],
        'comision_importe'  => ['valoracion', 'Comisión pactada (€)', 'moneda', []],

        // ── Bloque J · Tipo de captación y compromiso ─────────────────────
        'tipo_adquisicion'  => ['compromiso', 'Tipo de captación', 'select', ['obligatorio' => 1, 'protegido' => 1, 'filtrable' => 1, 'lista' => 'tipo_adquisicion']],
        'dias_comprometidos'=> ['compromiso', 'Días comprometidos', 'numero', ['condicion' => ['campo' => 'tipo_adquisicion', 'igual' => 'deposito_venta'], 'ayuda' => 'Plazo en el que se garantiza la venta o la compra.']],
        'compromiso_inicio' => ['compromiso', 'Inicio del compromiso', 'fecha', ['condicion' => ['campo' => 'tipo_adquisicion', 'igual' => 'deposito_venta']]],
        'compromiso_fin'    => ['compromiso', 'Fin del compromiso', 'fecha', ['condicion' => ['campo' => 'tipo_adquisicion', 'igual' => 'deposito_venta'], 'ayuda' => 'Se calcula con el inicio más los días comprometidos.']],
        'importe_garantizado' => ['compromiso', 'Importe garantizado', 'moneda', ['condicion' => ['campo' => 'tipo_adquisicion', 'igual' => 'deposito_venta']]],
        'terminos'          => ['compromiso', 'Términos del acuerdo', 'texto_largo', ['condicion' => ['campo' => 'tipo_adquisicion', 'igual' => 'deposito_venta']]],
        'acuerdo_path'      => ['compromiso', 'Acuerdo firmado', 'archivo', ['condicion' => ['campo' => 'tipo_adquisicion', 'igual' => 'deposito_venta']]],
        'vehiculo_entrega_id' => ['compromiso', 'Vehículo entregado a cambio', 'relacion', ['relacion' => 'flota', 'condicion' => ['campo' => 'tipo_adquisicion', 'igual' => 'permuta']]],

        // ── Bloque K · Seguimiento ────────────────────────────────────────
        'comercial_id'      => ['seguimiento', 'Comercial captador', 'relacion', ['obligatorio' => 1, 'protegido' => 1, 'en_tabla' => 1, 'filtrable' => 1, 'relacion' => 'users']],
        'estado'            => ['seguimiento', 'Estado', 'select', ['obligatorio' => 1, 'protegido' => 1, 'en_tabla' => 1, 'filtrable' => 1, 'lista' => 'estado']],
        'motivo_rechazo'    => ['seguimiento', 'Motivo del rechazo', 'select', ['lista' => 'motivo_rechazo', 'condicion' => ['campo' => 'estado', 'igual' => 'rechazada']]],
        'prioridad'         => ['seguimiento', 'Prioridad', 'select', ['lista' => 'prioridad', 'filtrable' => 1]],
        'proxima_accion'    => ['seguimiento', 'Próxima acción', 'texto', []],
        'proxima_accion_fecha' => ['seguimiento', 'Fecha de la próxima acción', 'fecha', []],
        'notas_internas'    => ['seguimiento', 'Notas internas', 'texto_largo', []],
    ];

    $out    = [];
    $ordenB = [];
    foreach ($raw as $clave => $d) {
        $bloque = $d[0];
        $ordenB[$bloque] = ($ordenB[$bloque] ?? 0) + 10;
        $ex = $d[3] ?? [];
        $out[$clave] = [
            'clave'       => $clave,
            'bloque'      => $bloque,
            'etiqueta'    => $d[1],
            'tipo'        => $d[2],
            'obligatorio' => (int)($ex['obligatorio'] ?? 0),
            'lista'       => $ex['lista'] ?? null,
            'ayuda'       => (string)($ex['ayuda'] ?? ''),
            'orden'       => $ordenB[$bloque],
            'en_tabla'    => (int)($ex['en_tabla'] ?? 0),
            'filtrable'   => (int)($ex['filtrable'] ?? 0),
            'exportable'  => 1,
            'protegido'   => (int)($ex['protegido'] ?? 0),
            'relacion'    => $ex['relacion'] ?? null,
            'condicion'   => $ex['condicion'] ?? null,
        ];
    }
    $cache = $out;
    return $cache;
}

/** Tipos de campo admitidos (los usa también el editor de configuración). */
function cv_campos_tipos(): array {
    return [
        'texto' => 'Texto corto', 'texto_largo' => 'Texto largo', 'numero' => 'Número entero',
        'decimal' => 'Número decimal', 'moneda' => 'Importe (€)', 'porcentaje' => 'Porcentaje (%)',
        'fecha' => 'Fecha', 'fechahora' => 'Fecha y hora', 'si_no' => 'Sí / No',
        'select' => 'Desplegable', 'multiselect' => 'Selección múltiple', 'url' => 'Enlace',
        'telefono' => 'Teléfono', 'email' => 'Email', 'archivo' => 'Archivo adjunto',
        'imagen' => 'Imagen', 'galeria' => 'Galería de imágenes', 'calculado' => 'Calculado',
        'relacion' => 'Relación con otro registro', 'estrellas' => 'Valoración por estrellas',
    ];
}

// ═══════════════════════════════════════════════════════════════════════════
// SIEMBRA IDEMPOTENTE EN cv_campos
// ═══════════════════════════════════════════════════════════════════════════

/**
 * Inserta en cv_campos los campos de sistema que aún no existan (por clave).
 * NUNCA toca los ya presentes: el administrador ha podido renombrarlos,
 * reordenarlos, moverlos de bloque u ocultarlos y eso manda.
 */
function cv_campos_sync(): void {
    static $hecho = false;
    if ($hecho) return;
    $hecho = true;
    $pdo = $GLOBALS['pdo'] ?? null;
    if (!$pdo instanceof PDO) return;
    // Esquema al día antes de sembrar definiciones: los campos nuevos de
    // sistema describen columnas reales que la migración runtime crea en
    // instalaciones anteriores a v1.5.0 (no-op con la marca de versión).
    if (function_exists('cv_schema_ensure')) {
        try { cv_schema_ensure(); } catch (Throwable $e) {}
    }
    try {
        $exist = $pdo->query('SELECT clave FROM cv_campos')->fetchAll(PDO::FETCH_COLUMN) ?: [];
    } catch (Throwable $e) { return; }
    $exist = array_flip(array_map('strval', $exist));

    $ins = null;
    foreach (cv_campos_sistema() as $clave => $d) {
        if (isset($exist[$clave])) continue;
        try {
            if ($ins === null) {
                $ins = $pdo->prepare('INSERT INTO cv_campos
                    (bloque, clave, etiqueta, tipo, obligatorio, valor_defecto, ayuda, validaciones, lista, relacion,
                     formula, orden, oculto, en_tabla, filtrable, exportable, es_sistema, protegido, created_at)
                    VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
            }
            $ins->execute([
                $d['bloque'], $clave, $d['etiqueta'], $d['tipo'], $d['obligatorio'], null, $d['ayuda'], null,
                $d['lista'], $d['relacion'], null, $d['orden'], 0, $d['en_tabla'], $d['filtrable'],
                $d['exportable'], 1, $d['protegido'], cv_now(),
            ]);
        } catch (Throwable $e) { error_log('[captacion campos] ' . $e->getMessage()); }
    }
}

/** Invalida la caché en memoria (tras crear/editar campos en la misma petición). */
function cv_campos_reset(): void {
    cv_campos(false, true);
}

// ═══════════════════════════════════════════════════════════════════════════
// LECTURA FUSIONADA
// ═══════════════════════════════════════════════════════════════════════════

/** Orden de los bloques (pestaña, bloque) para ordenar los campos igual que la ficha. */
function cv_bloques_orden(): array {
    static $cache = null;
    if ($cache !== null) return $cache;
    $pes = [];
    $blo = [];
    try {
        foreach ($GLOBALS['pdo']->query('SELECT clave, orden FROM cv_pestanas')->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
            $pes[(string)$r['clave']] = (int)$r['orden'];
        }
        foreach ($GLOBALS['pdo']->query('SELECT clave, pestana, orden FROM cv_bloques')->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
            $blo[(string)$r['clave']] = [$pes[(string)$r['pestana']] ?? 999, (int)$r['orden']];
        }
    } catch (Throwable $e) { $blo = []; }
    $cache = $blo;
    return $cache;
}

/**
 * Campos configurados: clave => fila de cv_campos fusionada con la condición y
 * la relación de la definición de sistema. Ordenados por pestaña, bloque y
 * orden del campo.
 */
function cv_campos(bool $incluirOcultos = false, bool $reset = false): array {
    static $cache = [];
    if ($reset) { $cache = []; return []; }
    $ck = $incluirOcultos ? 'all' : 'vis';
    if (isset($cache[$ck])) return $cache[$ck];

    cv_campos_sync();
    $sis   = cv_campos_sistema();
    $orden = cv_bloques_orden();
    $filas = [];
    try {
        $sql = 'SELECT * FROM cv_campos' . ($incluirOcultos ? '' : ' WHERE oculto = 0') . ' ORDER BY orden, id';
        $filas = $GLOBALS['pdo']->query($sql)->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) { $filas = []; }

    $out = [];
    foreach ($filas as $i => $r) {
        $clave = (string)$r['clave'];
        $def   = $sis[$clave] ?? null;
        $r['clave']       = $clave;
        $r['bloque']      = (string)($r['bloque'] ?? '');
        $r['tipo']        = (string)($r['tipo'] ?: 'texto');
        $r['etiqueta']    = (string)($r['etiqueta'] ?: $clave);
        $r['ayuda']       = (string)($r['ayuda'] ?? '');
        $r['obligatorio'] = (int)($r['obligatorio'] ?? 0);
        $r['oculto']      = (int)($r['oculto'] ?? 0);
        $r['en_tabla']    = (int)($r['en_tabla'] ?? 0);
        $r['filtrable']   = (int)($r['filtrable'] ?? 0);
        $r['exportable']  = (int)($r['exportable'] ?? 1);
        $r['es_sistema']  = (int)($r['es_sistema'] ?? 0);
        $r['protegido']   = (int)($r['protegido'] ?? 0);
        $r['orden']       = (int)($r['orden'] ?? 0);
        $r['relacion']    = $r['relacion'] ?: ($def['relacion'] ?? null);
        $r['condicion']   = $def['condicion'] ?? null;
        $r['_i']          = $i;
        $ob               = $orden[$r['bloque']] ?? [999, 999];
        $r['_sort']       = [$ob[0], $ob[1], $r['orden'], $i];
        $out[$clave]      = $r;
    }
    uasort($out, function ($a, $b) { return $a['_sort'] <=> $b['_sort']; });

    $cache[$ck] = $out;
    return $out;
}

function cv_campo(string $clave): ?array {
    $c = cv_campos(true);
    return $c[$clave] ?? null;
}

/** Campos visibles de un bloque, en su orden. */
function cv_campos_bloque(string $bloque, bool $incluirOcultos = false): array {
    $out = [];
    foreach (cv_campos($incluirOcultos) as $k => $c) {
        if ((string)$c['bloque'] === $bloque) $out[$k] = $c;
    }
    return $out;
}

/** Campos marcados como columna de la tabla del panel. */
function cv_campos_tabla(): array {
    $out = [];
    foreach (cv_campos() as $k => $c) if ($c['en_tabla'] === 1) $out[$k] = $c;
    return $out;
}
/** Campos por los que se puede filtrar en los listados. */
function cv_campos_filtrables(): array {
    $out = [];
    foreach (cv_campos() as $k => $c) if ($c['filtrable'] === 1) $out[$k] = $c;
    return $out;
}
/** Campos que salen en CSV/XLSX/PDF. */
function cv_campos_exportables(): array {
    $out = [];
    foreach (cv_campos() as $k => $c) if ($c['exportable'] === 1) $out[$k] = $c;
    return $out;
}
/** Campos creados por el administrador (viven en cv_valores, no en columnas). */
function cv_campos_personalizados(): array {
    $out = [];
    foreach (cv_campos(true) as $k => $c) if ($c['es_sistema'] !== 1) $out[$k] = $c;
    return $out;
}

// ═══════════════════════════════════════════════════════════════════════════
// BLOQUES Y PESTAÑAS VISIBLES
// ═══════════════════════════════════════════════════════════════════════════

/** Bloques visibles (opcionalmente los de una pestaña), clave => fila. */
function cv_bloques_visibles(?string $pestana = null): array {
    $out = [];
    try {
        $sql = 'SELECT * FROM cv_bloques WHERE oculto = 0' . ($pestana !== null ? ' AND pestana = ?' : '') . ' ORDER BY orden, id';
        $st  = $GLOBALS['pdo']->prepare($sql);
        $st->execute($pestana !== null ? [$pestana] : []);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) $out[(string)$r['clave']] = $r;
    } catch (Throwable $e) { $out = []; }
    return $out;
}

/** Pestañas visibles de la ficha, clave => fila. */
function cv_pestanas_visibles(): array {
    $out = [];
    try {
        foreach ($GLOBALS['pdo']->query('SELECT * FROM cv_pestanas WHERE oculto = 0 ORDER BY orden, id')->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
            $out[(string)$r['clave']] = $r;
        }
    } catch (Throwable $e) { $out = []; }
    return $out;
}

// ═══════════════════════════════════════════════════════════════════════════
// UTILIDADES INTERNAS DE RENDER
// ═══════════════════════════════════════════════════════════════════════════

/** Nombre del input: `campos[clave]` para los personalizados, `clave` para los de sistema. */
function cv_campo_name(array $campo): string {
    $clave = (string)$campo['clave'];
    return (int)($campo['es_sistema'] ?? 0) === 1 ? $clave : 'campos[' . $clave . ']';
}

/** Id HTML estable para el control de un campo. */
function cv_campo_id(array $campo): string {
    return 'cvf_' . preg_replace('/[^A-Za-z0-9_]/', '_', (string)$campo['clave']);
}

/** ¿Se cumple la condición de visibilidad del campo con estos valores? */
function cv_campo_visible(array $campo, array $valores): bool {
    $c = $campo['condicion'] ?? null;
    if (!is_array($c) || empty($c['campo'])) return true;
    $v = $valores[$c['campo']] ?? '';
    if (is_bool($v)) $v = $v ? '1' : '0';
    return (string)$v === (string)($c['igual'] ?? '');
}

/** Badge de una opción sin depender de la clave 'chip' (que cv_color_classes no expone). */
function cv_campo_badge(string $lista, ?string $clave): string {
    $o = cv_opt($lista, $clave);
    if (!$o) {
        $txt = (string)$clave;
        return $txt === '' ? '<span class="text-secondary text-xs">—</span>'
            : '<span class="text-[12.5px] text-primary">' . s($txt) . '</span>';
    }
    $c   = cv_color_classes((string)($o['color'] ?: 'slate'));
    $ico = !empty($o['icono']) ? '<i data-lucide="' . s((string)$o['icono']) . '" class="w-3 h-3"></i>' : '';
    return '<span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full border text-[11px] font-semibold whitespace-nowrap '
         . $c['badge'] . '">' . $ico . s((string)$o['etiqueta']) . '</span>';
}

/** Opciones de vehículos de Flota para los campos de relación (vacío si no está instalado). */
function cv_flota_options(): array {
    static $cache = null;
    if ($cache !== null) return $cache;
    $out = [];
    try {
        foreach ($GLOBALS['pdo']->query('SELECT id, matricula, marca, modelo FROM fl_vehiculos ORDER BY matricula')->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
            $out[(int)$r['id']] = trim((string)$r['matricula'] . ' · ' . (string)$r['marca'] . ' ' . (string)$r['modelo']);
        }
    } catch (Throwable $e) { $out = []; }
    $cache = $out;
    return $out;
}

/** Opciones de la relación de un campo (clients | users | flota). */
function cv_campo_relacion_options(?string $relacion): array {
    switch ((string)$relacion) {
        case 'clients': return cv_clients_options();
        case 'users':   return cv_users_options();
        case 'flota':   return cv_flota_options();
    }
    return [];
}

/** Enlace a la ficha del registro relacionado (o null si no aplica). */
function cv_campo_relacion_url(?string $relacion, int $id): ?string {
    if ($id <= 0) return null;
    switch ((string)$relacion) {
        case 'clients': return 'router.php?view=clientes&id=' . $id;
        case 'flota':   return 'router.php?view=flota_vehiculo&id=' . $id;
    }
    return null;
}

/** Etiqueta legible del valor de una relación. */
function cv_campo_relacion_label(?string $relacion, int $id): string {
    if ($id <= 0) return '—';
    $op = cv_campo_relacion_options($relacion);
    if (isset($op[$id])) return (string)$op[$id];
    if ((string)$relacion === 'users') return cv_user_name($id);
    if ((string)$relacion === 'clients') return cv_client_name($id);
    return '#' . $id;
}

// ═══════════════════════════════════════════════════════════════════════════
// RENDER DE FORMULARIO
// ═══════════════════════════════════════════════════════════════════════════

/**
 * Control completo de un campo: etiqueta + control + ayuda + error inline.
 * Los campos condicionales salen ocultos y el JS de cv_campos_js() los muestra
 * en cuanto el campo del que dependen toma el valor esperado.
 */
function cv_campo_input(array $campo, $valor, array $errors = [], ?int &$tabindex = null): string {
    $clave = (string)$campo['clave'];
    $tipo  = (string)($campo['tipo'] ?: 'texto');
    $name  = cv_campo_name($campo);
    $id    = cv_campo_id($campo);
    $req   = (int)($campo['obligatorio'] ?? 0) === 1;
    $lista = (string)($campo['lista'] ?? '');
    $cls   = cv_input_cls($errors, $clave);
    $val   = is_array($valor) ? implode(',', $valor) : (string)($valor ?? '');

    $tab = '';
    if ($tabindex !== null) { $tabindex++; $tab = ' tabindex="' . (int)$tabindex . '"'; }
    $reqAttr = $req ? ' required' : '';
    $base    = ' id="' . s($id) . '" name="' . s($name) . '"' . $tab . ' class="' . $cls . '"';

    $control = '';
    switch ($tipo) {
        case 'texto_largo':
            $control = '<textarea' . $base . ' rows="3"' . $reqAttr . '>' . s($val) . '</textarea>';
            break;

        case 'numero':
            $control = '<input type="number" step="1"' . $base . ' value="' . s($val) . '"' . $reqAttr . '>';
            break;

        case 'decimal':
            $control = '<input type="text" inputmode="decimal"' . $base . ' value="' . s($val) . '" placeholder="0,0"' . $reqAttr . '>';
            break;

        case 'moneda':
            $control = '<div class="relative"><input type="text" inputmode="decimal"' . $base . ' value="' . s($val) . '" placeholder="0,00"' . $reqAttr . '>'
                     . '<span class="absolute right-2.5 top-1.5 text-[12px] text-slate-400">€</span></div>';
            break;

        case 'porcentaje':
            $control = '<div class="relative"><input type="text" inputmode="decimal"' . $base . ' value="' . s($val) . '" placeholder="0,00"' . $reqAttr . '>'
                     . '<span class="absolute right-2.5 top-1.5 text-[12px] text-slate-400">%</span></div>';
            break;

        case 'fecha':
            $control = '<input type="date"' . $base . ' value="' . s(substr($val, 0, 10)) . '"' . $reqAttr . '>';
            break;

        case 'fechahora':
            $iso = $val !== '' ? str_replace(' ', 'T', substr($val, 0, 16)) : '';
            $control = '<input type="datetime-local"' . $base . ' value="' . s($iso) . '"' . $reqAttr . '>';
            break;

        case 'si_no':
            // Hidden con "0" DELANTE del checkbox: sin él, las acciones que solo
            // procesan los campos presentes en $_POST perderían el "no".
            $on = ($val !== '' && $val !== '0');
            $control = '<input type="hidden" name="' . s($name) . '" value="0">'
                     . '<label class="inline-flex items-center gap-2 cursor-pointer select-none" style="min-height:40px">'
                     . '<input type="checkbox" id="' . s($id) . '" name="' . s($name) . '" value="1"' . $tab . ($on ? ' checked' : '')
                     . ' class="w-4 h-4 rounded border-slate-300 text-indigo-600">'
                     . '<span class="text-[12.5px] text-slate-600">Sí</span></label>';
            break;

        case 'select':
            $control = '<select' . $base . $reqAttr . '>' . ($lista !== '' ? cv_opt_options($lista, $val) : '<option value="">—</option>') . '</select>';
            break;

        case 'multiselect':
            $sel = array_filter(array_map('trim', explode(',', $val)), function ($x) { return $x !== ''; });
            $opts = '';
            foreach (($lista !== '' ? cv_opciones($lista) : []) as $k => $o) {
                $opts .= '<option value="' . s((string)$k) . '"' . (in_array((string)$k, $sel, true) ? ' selected' : '') . '>' . s((string)$o['etiqueta']) . '</option>';
            }
            $control = '<select multiple id="' . s($id) . '" name="' . s($name) . '[]"' . $tab . ' class="' . $cls . '" size="4">' . $opts . '</select>';
            break;

        case 'url':
            $control = '<div class="flex items-center gap-1.5"><input type="url"' . $base . ' value="' . s($val) . '" placeholder="https://…"' . $reqAttr . '>';
            if ($val !== '') {
                $control .= '<a href="' . s($val) . '" target="_blank" rel="noopener" hx-boost="false"
                               class="shrink-0 inline-flex items-center gap-1 px-2 py-1.5 rounded-lg border border-slate-300 text-[11.5px] font-semibold text-slate-600 hover:bg-slate-50" title="Abrir en una pestaña nueva">
                               <i data-lucide="external-link" class="w-3.5 h-3.5"></i></a>';
            }
            $control .= '</div>';
            break;

        case 'telefono':
            $control = '<input type="tel"' . $base . ' value="' . s($val) . '" placeholder="600 00 00 00"' . $reqAttr . '>';
            break;

        case 'email':
            $control = '<input type="email"' . $base . ' value="' . s($val) . '" placeholder="nombre@correo.com"' . $reqAttr . '>';
            break;

        case 'archivo':
        case 'imagen':
            $accept  = $tipo === 'imagen' ? ' accept="image/*"' : '';
            $control = '<input type="file" id="' . s($id) . '" name="' . s($name) . '"' . $accept . $tab . ' class="w-full text-[12px] text-slate-600">';
            if ($val !== '') {
                $control .= '<p class="text-[11px] text-slate-500 mt-1 flex items-center gap-1">'
                          . '<i data-lucide="paperclip" class="w-3 h-3"></i>Ya hay un archivo guardado. Si subes otro, lo sustituye.</p>';
            }
            break;

        case 'galeria':
            $control = '<input type="file" multiple accept="image/*" id="' . s($id) . '" name="' . s($name) . '[]"' . $tab . ' class="w-full text-[12px] text-slate-600">';
            break;

        case 'calculado':
            $control = '<div class="' . $cls . ' bg-slate-50 text-slate-500">' . ($val !== '' ? s($val) : '—') . '</div>'
                     . '<input type="hidden" name="' . s($name) . '" value="' . s($val) . '">';
            break;

        case 'relacion':
            $rel  = $campo['relacion'] ?? null;
            $opts = cv_campo_relacion_options($rel);
            if (!$opts && (int)$val > 0) $opts = [(int)$val => cv_campo_relacion_label($rel, (int)$val)];
            $o = '<option value="">— Selecciona —</option>';
            foreach ($opts as $k => $lab) {
                $o .= '<option value="' . (int)$k . '"' . ((string)$k === $val ? ' selected' : '') . '>' . s((string)$lab) . '</option>';
            }
            $control = '<select' . $base . $reqAttr . '>' . $o . '</select>';
            break;

        case 'estrellas':
            $control = '<div class="flex items-center gap-1" style="min-height:40px">';
            for ($i = 1; $i <= 5; $i++) {
                $control .= '<label class="cursor-pointer inline-flex items-center gap-1 text-[12px] text-slate-600">'
                          . '<input type="radio" name="' . s($name) . '" value="' . $i . '"' . ((string)$i === $val ? ' checked' : '')
                          . ' class="w-3.5 h-3.5 text-amber-500">' . $i . '</label>';
            }
            $control .= '</div>';
            break;

        default: // texto
            $control = '<input type="text"' . $base . ' value="' . s($val) . '"' . $reqAttr . '>';
    }

    $ancho = in_array($tipo, ['texto_largo', 'galeria'], true) ? ' sm:col-span-2 lg:col-span-3' : '';
    $cond  = '';
    $style = '';
    if (is_array($campo['condicion'] ?? null) && !empty($campo['condicion']['campo'])) {
        $cond  = ' data-cv-cond="' . s(json_encode($campo['condicion'], JSON_UNESCAPED_UNICODE)) . '"';
        $style = ' style="display:none"';   // el JS lo muestra si se cumple
    }

    $h  = '<div class="cv-campo' . $ancho . '" data-cv-campo="' . s($clave) . '"' . $cond . $style . '>';
    $h .= cv_label((string)$campo['etiqueta'], $req);
    $h .= $control;
    if ((string)($campo['ayuda'] ?? '') !== '') {
        $h .= '<p class="text-[11px] text-slate-500 mt-1 leading-snug">' . s((string)$campo['ayuda']) . '</p>';
    }
    $h .= cv_field_error($errors, $clave);
    return $h . '</div>';
}

/**
 * Sección colapsable de un bloque con todos sus campos en rejilla responsive
 * (1 columna en móvil, 2 en tableta, 3 en escritorio). El ⚙️ solo lo ve el
 * administrador y abre la configuración de ese bloque.
 *
 * $acciones (opcional, SIEMPRE el último parámetro para no romper las llamadas
 * existentes) es HTML que se inserta en la cabecera del bloque, justo antes del
 * ⚙️: lo usa la edición en línea de la ficha para su botón de cancelar.
 */
function cv_bloque_form(array $bloque, array $valores, array $errors = [], ?int &$tabindex = null, string $acciones = ''): string {
    $clave  = (string)($bloque['clave'] ?? '');
    $campos = cv_campos_bloque($clave);

    $h  = '<details open class="bg-surface rounded-xl border border-slate-200 mb-3 overflow-hidden" data-cv-bloque="' . s($clave) . '">';
    $h .= '<summary class="flex items-center gap-2 px-3.5 py-2.5 cursor-pointer select-none bg-slate-50/60 border-b border-slate-100">'
        . '<i data-lucide="' . s((string)($bloque['icono'] ?: 'square-dashed')) . '" class="w-4 h-4 text-indigo-500"></i>'
        . '<span class="text-[13px] font-semibold text-primary">' . s((string)($bloque['nombre'] ?: $clave)) . '</span>'
        . '<span class="ml-auto text-[11px] text-secondary">' . count($campos) . ' campos</span>'
        . $acciones
        . cv_bloque_config_link($clave)
        . '</summary>';
    $h .= '<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3 p-3.5">';
    if (!$campos) {
        // Bloques sin columnas propias (p. ej. Documentación, cuyo contenido es
        // el checklist de la ficha) o vaciados desde Configuración.
        $h .= '<p class="text-[12px] text-secondary sm:col-span-2 lg:col-span-3">Este bloque todavía no tiene campos configurados.</p>';
    }
    foreach ($campos as $campo) {
        $clv = (string)$campo['clave'];
        $v   = (int)($campo['es_sistema'] ?? 0) === 1
            ? ($valores[$clv] ?? null)
            : ($valores['campos'][$clv] ?? ($valores[$clv] ?? null));
        $h  .= cv_campo_input($campo, $v, $errors, $tabindex);
    }
    return $h . '</div></details>';
}

/** ⚙️ del bloque (solo administrador) hacia capt_config con ese bloque abierto. */
function cv_bloque_config_link(string $bloqueClave): string {
    if (!cv_es_admin()) return '';
    $url = 'router.php?view=capt_config&bloque=' . rawurlencode($bloqueClave);
    return '<span onclick="event.stopPropagation()" class="inline-flex">'
         . '<a href="' . s($url) . '" hx-get="' . s($url) . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
              title="Configurar los campos de este bloque"
              class="w-6 h-6 rounded-md border border-slate-200 bg-white text-slate-500 hover:text-indigo-600 hover:border-indigo-300 inline-flex items-center justify-center">'
         . '<i data-lucide="settings-2" class="w-3.5 h-3.5"></i></a></span>';
}

// ═══════════════════════════════════════════════════════════════════════════
// RENDER DE FICHA (SOLO LECTURA)
// ═══════════════════════════════════════════════════════════════════════════

/** Presentación de solo lectura del valor de un campo. */
function cv_campo_valor_html(array $campo, $valor): string {
    $tipo  = (string)($campo['tipo'] ?: 'texto');
    $lista = (string)($campo['lista'] ?? '');
    $val   = is_array($valor) ? implode(',', $valor) : (string)($valor ?? '');
    $vacio = '<span class="text-secondary text-xs">—</span>';

    switch ($tipo) {
        case 'si_no':
            $on = ($val !== '' && $val !== '0');
            return '<span class="inline-flex items-center gap-1 text-[12.5px] font-semibold ' . ($on ? 'text-emerald-600' : 'text-slate-500') . '">'
                 . '<i data-lucide="' . ($on ? 'check-circle-2' : 'circle-x') . '" class="w-3.5 h-3.5"></i>' . ($on ? 'Sí' : 'No') . '</span>';

        case 'moneda':
            return $val === '' ? $vacio : '<span class="text-[12.5px] font-semibold text-primary">' . s(cv_money($val)) . '</span>';

        case 'porcentaje':
            return $val === '' ? $vacio : '<span class="text-[12.5px] text-primary">' . s(number_format((float)$val, 2, ',', '.')) . ' %</span>';

        case 'decimal':
            return $val === '' ? $vacio : '<span class="text-[12.5px] text-primary">' . s(number_format((float)$val, 2, ',', '.')) . '</span>';

        case 'numero':
            if ($val === '') return $vacio;
            $n = (string)$campo['clave'] === 'km' ? cv_km($val) : number_format((float)$val, 0, ',', '.');
            if ((string)$campo['clave'] === 'anio') $n = (string)(int)$val;
            return '<span class="text-[12.5px] text-primary">' . s($n) . '</span>';

        case 'fecha':
            return $val === '' ? $vacio : '<span class="text-[12.5px] text-primary">' . s(cv_date_es($val)) . '</span>';

        case 'fechahora':
            return $val === '' ? $vacio : '<span class="text-[12.5px] text-primary">' . s(cv_datetime_es($val)) . '</span>';

        case 'select':
            return $val === '' ? $vacio : cv_campo_badge($lista !== '' ? $lista : (string)$campo['clave'], $val);

        case 'multiselect':
            if ($val === '') return $vacio;
            $h = '<span class="inline-flex flex-wrap gap-1">';
            foreach (array_filter(array_map('trim', explode(',', $val))) as $k) {
                $h .= cv_campo_badge($lista !== '' ? $lista : (string)$campo['clave'], $k);
            }
            return $h . '</span>';

        case 'url':
            return $val === '' ? $vacio
                : '<a href="' . s($val) . '" target="_blank" rel="noopener" hx-boost="false"
                     class="text-[12.5px] text-indigo-600 hover:underline inline-flex items-center gap-1 break-all">'
                  . '<i data-lucide="external-link" class="w-3.5 h-3.5 shrink-0"></i>' . s($val) . '</a>';

        case 'telefono':
            if ($val === '') return $vacio;
            $wa = cv_norm_tel($val);
            $h  = '<span class="inline-flex items-center gap-2">'
                . '<a href="tel:' . s(preg_replace('/[^0-9+]/', '', $val)) . '" hx-boost="false" class="text-[12.5px] text-indigo-600 hover:underline">' . s($val) . '</a>';
            if ($wa !== '') {
                $h .= '<a href="https://wa.me/34' . s($wa) . '" target="_blank" rel="noopener" hx-boost="false" title="Abrir WhatsApp"
                         class="text-emerald-600 hover:text-emerald-500"><i data-lucide="message-circle" class="w-3.5 h-3.5"></i></a>';
            }
            return $h . '</span>';

        case 'email':
            return $val === '' ? $vacio
                : '<a href="mailto:' . s($val) . '" hx-boost="false" class="text-[12.5px] text-indigo-600 hover:underline break-all">' . s($val) . '</a>';

        case 'archivo':
        case 'imagen':
        case 'galeria':
            return $val === '' ? $vacio
                : '<span class="inline-flex items-center gap-1 text-[12.5px] text-primary"><i data-lucide="paperclip" class="w-3.5 h-3.5 text-slate-400"></i>Adjunto guardado</span>';

        case 'estrellas':
            if ($val === '') return $vacio;
            $n = max(0, min(5, (int)$val));
            $h = '<span class="inline-flex items-center gap-0.5 text-amber-500" title="' . $n . ' de 5">';
            for ($i = 1; $i <= 5; $i++) {
                $h .= '<i data-lucide="star" class="w-3.5 h-3.5' . ($i <= $n ? '' : ' text-slate-300') . '"></i>';
            }
            return $h . '</span>';

        case 'relacion':
            $id = (int)$val;
            if ($id <= 0) return $vacio;
            $lab = cv_campo_relacion_label($campo['relacion'] ?? null, $id);
            $url = cv_campo_relacion_url($campo['relacion'] ?? null, $id);
            return $url === null
                ? '<span class="text-[12.5px] text-primary">' . s($lab) . '</span>'
                : '<a href="' . s($url) . '" hx-get="' . s($url) . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                     class="text-[12.5px] text-indigo-600 hover:underline">' . s($lab) . '</a>';

        case 'texto_largo':
            return $val === '' ? $vacio : '<p class="text-[12.5px] text-primary whitespace-pre-line leading-snug">' . s($val) . '</p>';

        default:
            return $val === '' ? $vacio : '<span class="text-[12.5px] text-primary">' . s($val) . '</span>';
    }
}

/**
 * Bloque en modo lectura para la ficha: mismos campos, mismo ⚙️, sin controles.
 * Los campos condicionales que no se cumplen no se pintan.
 *
 * $acciones (opcional, SIEMPRE el último parámetro para no romper las llamadas
 * existentes) es HTML que se inserta en la cabecera del bloque, justo antes del
 * ⚙️: de ahí cuelga el botón «Editar» de la edición en línea de la ficha.
 */
function cv_bloque_ficha(array $bloque, array $captacion, string $acciones = ''): string {
    $clave  = (string)($bloque['clave'] ?? '');
    $campos = cv_campos_bloque($clave);
    if (!$campos) return '';

    $custom = [];
    foreach ($campos as $c) {
        if ((int)($c['es_sistema'] ?? 0) !== 1) { $custom = cv_valores_de((int)($captacion['id'] ?? 0)); break; }
    }

    $h  = '<div class="bg-surface rounded-xl border border-slate-200 mb-3 overflow-hidden" data-cv-bloque="' . s($clave) . '">';
    $h .= '<div class="flex items-center gap-2 px-3.5 py-2.5 bg-slate-50/60 border-b border-slate-100">'
        . '<i data-lucide="' . s((string)($bloque['icono'] ?: 'square-dashed')) . '" class="w-4 h-4 text-indigo-500"></i>'
        . '<span class="text-[13px] font-semibold text-primary">' . s((string)($bloque['nombre'] ?: $clave)) . '</span>'
        . '<span class="ml-auto"></span>' . $acciones . cv_bloque_config_link($clave)
        . '</div>';
    $h .= '<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-x-4 gap-y-3 p-3.5">';
    $n = 0;
    foreach ($campos as $campo) {
        if (!cv_campo_visible($campo, $captacion)) continue;
        $clv = (string)$campo['clave'];
        $v   = (int)($campo['es_sistema'] ?? 0) === 1 ? ($captacion[$clv] ?? null) : ($custom[$clv] ?? null);
        $ancho = (string)$campo['tipo'] === 'texto_largo' ? ' sm:col-span-2 lg:col-span-3' : '';
        $h .= '<div class="' . trim('min-w-0' . $ancho) . '">'
            . '<p class="text-[11px] text-secondary mb-0.5">' . s((string)$campo['etiqueta']) . '</p>'
            . cv_campo_valor_html($campo, $v) . '</div>';
        $n++;
    }
    if ($n === 0) $h .= '<p class="text-[12px] text-secondary">Este bloque no tiene campos visibles.</p>';
    return $h . '</div></div>';
}

// ═══════════════════════════════════════════════════════════════════════════
// JS DE CONDICIONALIDAD
// ═══════════════════════════════════════════════════════════════════════════

/**
 * Muestra/oculta por delegación los contenedores con data-cv-cond según el
 * valor actual del campo del que dependen. Se evalúa al cargar, en cada
 * input/change y tras cada swap de HTMX.
 */
function cv_campos_js(): string {
    return <<<'HTML'
<script data-fragment-script="cv-campos-cond">
(function () {
  if (window.__cvCamposCondInit) return;
  window.__cvCamposCondInit = true;

  function valorDe(nombre) {
    var els = document.getElementsByName(nombre);
    if (!els || !els.length) return null;
    var marcado = null, respaldo = null, hayCheck = false;
    for (var i = 0; i < els.length; i++) {
      var e = els[i], t = (e.type || '').toLowerCase();
      if (t === 'checkbox') { hayCheck = true; if (e.checked) marcado = e.value; }
      else if (t === 'radio') { if (e.checked) marcado = e.value; }
      else if (t === 'hidden') { if (respaldo === null) respaldo = e.value; }
      else if (marcado === null) marcado = e.value;
    }
    if (marcado !== null) return marcado;
    if (hayCheck) return '0';
    return respaldo !== null ? respaldo : '';
  }

  function aplicar() {
    var nodos = document.querySelectorAll('[data-cv-cond]');
    for (var i = 0; i < nodos.length; i++) {
      var el = nodos[i], cond = null;
      try { cond = JSON.parse(el.getAttribute('data-cv-cond') || 'null'); } catch (e) { cond = null; }
      if (!cond || !cond.campo) continue;
      var v = valorDe(cond.campo);
      if (v === null) continue;                       // el campo del que depende no está en pantalla
      el.style.display = (String(v) === String(cond.igual)) ? '' : 'none';
    }
  }

  document.addEventListener('input', aplicar);
  document.addEventListener('change', aplicar);
  document.addEventListener('htmx:afterSwap', aplicar);
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', aplicar);
  else aplicar();
  window.cvCamposCond = aplicar;
})();
</script>
HTML;
}

// ═══════════════════════════════════════════════════════════════════════════
// VALORES DE LOS CAMPOS PERSONALIZADOS (cv_valores)
// ═══════════════════════════════════════════════════════════════════════════

/** Valores personalizados de una captación: campo_clave => valor. */
function cv_valores_de(int $captacionId): array {
    if ($captacionId <= 0) return [];
    $out = [];
    try {
        $st = $GLOBALS['pdo']->prepare('SELECT campo_clave, valor FROM cv_valores WHERE captacion_id = ?');
        $st->execute([$captacionId]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
            $out[(string)$r['campo_clave']] = $r['valor'];
        }
    } catch (Throwable $e) { $out = []; }
    return $out;
}

/**
 * Upsert de los campos personalizados presentes en $post['campos'].
 * Audita cada cambio con cv_audit($id, 'campo', $etiqueta, $old, $new).
 * Devuelve el número de valores modificados.
 */
function cv_valores_guardar(int $captacionId, array $post): int {
    if ($captacionId <= 0) return 0;
    $in = $post['campos'] ?? null;
    if (!is_array($in)) return 0;
    $pdo    = $GLOBALS['pdo'] ?? null;
    if (!$pdo instanceof PDO) return 0;
    $actual = cv_valores_de($captacionId);
    $n = 0;
    foreach (cv_campos_personalizados() as $clave => $campo) {
        if (!array_key_exists($clave, $in)) continue;
        $nuevo = $in[$clave];
        if (is_array($nuevo)) $nuevo = implode(',', array_map('strval', $nuevo));
        $nuevo = trim((string)$nuevo);
        $viejo = (string)($actual[$clave] ?? '');
        if ($viejo === $nuevo) continue;
        try {
            $st = $pdo->prepare('SELECT id FROM cv_valores WHERE captacion_id = ? AND campo_id = ?');
            $st->execute([$captacionId, (int)$campo['id']]);
            $rowId = (int)($st->fetchColumn() ?: 0);
            if ($rowId > 0) {
                $pdo->prepare('UPDATE cv_valores SET valor = ?, campo_clave = ?, updated_at = ? WHERE id = ?')
                    ->execute([$nuevo, $clave, cv_now(), $rowId]);
            } else {
                $pdo->prepare('INSERT INTO cv_valores (captacion_id, campo_id, campo_clave, valor, updated_at) VALUES (?,?,?,?,?)')
                    ->execute([$captacionId, (int)$campo['id'], $clave, $nuevo, cv_now()]);
            }
        } catch (Throwable $e) { error_log('[captacion valores] ' . $e->getMessage()); continue; }
        cv_audit($captacionId, 'campo', (string)$campo['etiqueta'], $viejo, $nuevo);
        $n++;
    }
    return $n;
}

/** Borra todos los valores de un campo personalizado (al eliminarlo en Configuración). */
function cv_valores_borrar_campo(int $campoId): int {
    if ($campoId <= 0) return 0;
    try {
        $st = $GLOBALS['pdo']->prepare('DELETE FROM cv_valores WHERE campo_id = ?');
        $st->execute([$campoId]);
        return $st->rowCount();
    } catch (Throwable $e) { return 0; }
}

/**
 * Cuántas captaciones tienen ese campo relleno (doble aviso antes de borrar).
 * La clave se valida SIEMPRE contra la whitelist de cv_campos_sistema() antes
 * de tocar SQL: nunca se interpola una clave sin comprobar.
 */
function cv_campo_uso(string $clave): int {
    $pdo = $GLOBALS['pdo'] ?? null;
    if (!$pdo instanceof PDO) return 0;

    $sistema = cv_campos_sistema();
    if (isset($sistema[$clave])) {
        $col = (string)$sistema[$clave]['clave'];        // columna real, ya validada
        if (!preg_match('/^[a-z0-9_]+$/', $col)) return 0;
        try {
            $st = $pdo->query('SELECT COUNT(*) FROM cv_captaciones
                               WHERE deleted_at IS NULL AND ' . $col . ' IS NOT NULL AND ' . $col . " <> ''");
            return (int)($st->fetchColumn() ?: 0);
        } catch (Throwable $e) { return 0; }
    }

    try {
        $st = $pdo->prepare("SELECT COUNT(DISTINCT captacion_id) FROM cv_valores
                             WHERE campo_clave = ? AND valor IS NOT NULL AND valor <> ''");
        $st->execute([$clave]);
        return (int)($st->fetchColumn() ?: 0);
    } catch (Throwable $e) { return 0; }
}
