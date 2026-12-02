<?php
/**
 * Escrituras de las secciones Catálogo (cat_*), Almacén (alm_*) y Compras
 * (cmp_*). Cada fichero actions/gtcat_*.php, gtalm_*.php y gtcmp_*.php pasa el
 * guard del módulo y llama a gtinv_accion('<op>'). Nunca imprimen nada:
 * devuelven {ok, message|error}.
 */

require_once __DIR__ . '/compras.php';

if (!function_exists('gtinv_accion')) {
    function gtinv_accion(string $op, PDO $pdo, array $post, array $files, ?int $uid): array
    {
        // Todo el DDL antes de abrir cualquier transacción.
        gtalm_prepare($pdo);
        $uid = $uid ?: null;
        $avisar = [];
        try {
            $r = match (true) {
                str_starts_with($op, 'cat_') => gtcat_accion($op, $pdo, $post, $files, $uid),
                str_starts_with($op, 'alm_') => gtalm_accion($op, $pdo, $post, $uid),
                str_starts_with($op, 'cmp_') => gtcmp_accion($op, $pdo, $post, $uid, $avisar),
                default => ['ok' => false, 'error' => 'Operación no reconocida.'],
            };
        } catch (GtStockException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            return ['ok' => false, 'error' => $e->getMessage()];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('[gestion_taller] gtinv_accion ' . $op . ': ' . $e->getMessage());
            return ['ok' => false, 'error' => 'No se pudo completar la operación.'];
        }
        gtcmp_notificar_recibidas($pdo, $avisar);
        return $r;
    }
}

if (!function_exists('gtinv_tx')) {
    /** Ejecuta $fn en una transacción; si lanza, deshace y relanza. */
    function gtinv_tx(PDO $pdo, callable $fn)
    {
        $pdo->beginTransaction();
        try {
            $r = $fn();
            $pdo->commit();
            return $r;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }
}

/* ------------------------------------------------------------------ */
/* Catálogo                                                            */
/* ------------------------------------------------------------------ */

if (!function_exists('gtcat_precio_upsert')) {
    function gtcat_precio_upsert(PDO $pdo, int $piezaId, int $supplierId, ?float $coste, ?string $ref, ?int $plazo = null, ?string $notas = null, bool $soloCoste = false): void
    {
        $st = $pdo->prepare('SELECT id FROM mod_gt_cat_precios WHERE pieza_id = ? AND supplier_id = ?');
        $st->execute([$piezaId, $supplierId]);
        $id = (int) ($st->fetchColumn() ?: 0);
        if ($id > 0) {
            if ($soloCoste) {
                $pdo->prepare('UPDATE mod_gt_cat_precios SET coste = COALESCE(?, coste), ref_proveedor = COALESCE(?, ref_proveedor), updated_at = ? WHERE id = ?')
                    ->execute([$coste, $ref, gtinv_now(), $id]);
            } else {
                $pdo->prepare('UPDATE mod_gt_cat_precios SET coste = ?, ref_proveedor = ?, plazo_dias = ?, notas = ?, updated_at = ? WHERE id = ?')
                    ->execute([(float) $coste, $ref, $plazo, $notas, gtinv_now(), $id]);
            }
            return;
        }
        $pdo->prepare('INSERT INTO mod_gt_cat_precios (pieza_id, supplier_id, ref_proveedor, coste, plazo_dias, notas, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?)')
            ->execute([$piezaId, $supplierId, $ref, (float) $coste, $plazo, $notas, gtinv_now()]);
    }
}

if (!function_exists('gtcat_tipos_post')) {
    /** Tipos de vehículo compatibles marcados en la ficha (CSV) o null = todos. */
    function gtcat_tipos_post(array $post): ?string
    {
        $validos = function_exists('gtv_tipos') ? array_keys(gtv_tipos()) : [];
        if ($validos === [] && is_file(__DIR__ . '/vehiculos.php')) {
            require_once __DIR__ . '/vehiculos.php';
            $validos = array_keys(gtv_tipos());
        }
        $sel = array_values(array_intersect(array_map('strval', (array) ($post['tipos_vehiculo'] ?? [])), $validos));
        return $sel === [] || count($sel) === count($validos) ? null : implode(',', $sel);
    }
}

if (!function_exists('gtcat_accion')) {
    function gtcat_accion(string $op, PDO $pdo, array $post, array $files, ?int $uid): array
    {
        $ahora = gtinv_now();
        switch ($op) {
            case 'cat_guardar':
                $id = (int) ($post['id'] ?? 0);
                $actual = $id > 0 ? gtcat_pieza($pdo, $id) : null;
                if ($id > 0 && $actual === null) {
                    return ['ok' => false, 'error' => 'La pieza ya no existe.'];
                }
                $nombre = gtinv_txt($post, 'nombre');
                if ($nombre === '') {
                    return ['ok' => false, 'error' => 'El nombre de la pieza es obligatorio.'];
                }
                $ref = strtoupper(gtinv_txt($post, 'referencia', 80));
                if ($ref === '') {
                    $ref = $actual['referencia'] ?? gtcat_siguiente_referencia($pdo);
                }
                $dup = $pdo->prepare('SELECT id FROM mod_gt_cat_piezas WHERE referencia = ? AND id <> ?');
                $dup->execute([$ref, $id]);
                if ($dup->fetchColumn()) {
                    return ['ok' => false, 'error' => 'Ya hay otra pieza con la referencia «' . $ref . '».'];
                }
                $unidad = gtinv_txt($post, 'unidad', 20);
                if (!isset(gtcat_unidades()[$unidad])) {
                    $unidad = 'ud';
                }
                $proveedor = (int) ($post['proveedor_id'] ?? 0);
                if ($proveedor > 0 && gtcmp_proveedor($pdo, $proveedor) === null) {
                    $proveedor = 0;
                }
                $coste = max(0.0, (float) (gtinv_num($post['coste'] ?? '') ?? 0));
                $margen = gtinv_num($post['margen'] ?? '');
                $pvp = gtinv_num($post['pvp'] ?? '');
                if ($pvp === null && $margen !== null) {
                    $pvp = gtcat_pvp_desde_margen($coste, $margen);
                } elseif ($pvp !== null && $coste > 0) {
                    $margen = round(($pvp / $coste - 1) * 100, 2);
                }
                $min = max(0.0, (float) (gtinv_num($post['stock_minimo'] ?? '') ?? 0));
                $max = max(0.0, (float) (gtinv_num($post['stock_maximo'] ?? '') ?? 0));
                if ($max > 0 && $max < $min) {
                    return ['ok' => false, 'error' => 'El stock máximo no puede ser menor que el mínimo.'];
                }
                $vals = [
                    'referencia' => $ref,
                    'nombre' => $nombre,
                    'marca' => gtinv_null(gtinv_txt($post, 'marca', 120)),
                    'familia' => gtinv_null(gtinv_txt($post, 'familia', 120)),
                    'codigo_barras' => gtinv_null(gtinv_txt($post, 'codigo_barras', 64)),
                    'ref_proveedor' => gtinv_null(gtinv_txt($post, 'ref_proveedor', 120)),
                    'proveedor_id' => $proveedor ?: null,
                    'unidad' => $unidad,
                    'decimales' => gtcat_unidades()[$unidad][1],
                    'es_servicio' => !empty($post['es_servicio']) ? 1 : 0,
                    'coste' => round($coste, 4),
                    'margen' => $margen,
                    'pvp' => round(max(0.0, (float) $pvp), 2),
                    'iva' => (float) (gtinv_num($post['iva'] ?? '') ?? 21),
                    'compatibilidad' => gtinv_null(gtinv_txt($post, 'compatibilidad', 2000)),
                    'tipos_vehiculo' => gtcat_tipos_post($post),
                    'ubicacion' => gtinv_null(gtinv_txt($post, 'ubicacion', 120)),
                    'stock_minimo' => $min,
                    'stock_maximo' => $max,
                    'notas' => gtinv_null(gtinv_txt($post, 'notas', 4000)),
                    'updated_at' => $ahora,
                ];
                if ($actual !== null && (int) $actual['es_servicio'] === 0 && $vals['es_servicio'] === 1 && abs((float) $actual['stock_actual']) > 0.0000001) {
                    return ['ok' => false, 'error' => 'La pieza tiene existencias: regulariza el stock a 0 antes de convertirla en servicio.'];
                }
                $stockIni = max(0.0, (float) (gtinv_num($post['stock_inicial'] ?? '') ?? 0));
                return gtinv_tx($pdo, static function () use ($pdo, $id, $vals, $ahora, $uid, $stockIni, $coste, $proveedor): array {
                    if ($id > 0) {
                        $sets = implode(', ', array_map(static fn ($k) => $k . ' = ?', array_keys($vals)));
                        $pdo->prepare('UPDATE mod_gt_cat_piezas SET ' . $sets . ' WHERE id = ?')->execute(array_merge(array_values($vals), [$id]));
                        $msg = 'Pieza guardada.';
                    } else {
                        $vals['created_by'] = $uid;
                        $vals['created_at'] = $ahora;
                        $pdo->prepare('INSERT INTO mod_gt_cat_piezas (' . implode(', ', array_keys($vals)) . ') VALUES (' . implode(', ', array_fill(0, count($vals), '?')) . ')')->execute(array_values($vals));
                        $id = (int) $pdo->lastInsertId();
                        if ($stockIni > 0 && $vals['es_servicio'] === 0) {
                            gtalm_mover($pdo, $id, $stockIni, 'entrada', ['nota' => 'Stock inicial al dar de alta'], $coste > 0 ? $coste : null, $uid);
                        }
                        $msg = 'Pieza ' . $vals['referencia'] . ' creada.';
                        gtinv_ir_a('gtcat_ficha', ['id' => $id]);
                    }
                    if ($proveedor > 0 && $coste > 0) {
                        gtcat_precio_upsert($pdo, $id, $proveedor, $coste, $vals['ref_proveedor'], null, null, true);
                    }
                    return ['ok' => true, 'message' => $msg, 'id' => $id];
                });

            case 'cat_estado':
                $id = (int) ($post['id'] ?? 0);
                $activo = !empty($post['activo']) ? 1 : 0;
                $st = $pdo->prepare('UPDATE mod_gt_cat_piezas SET activo = ?, updated_at = ? WHERE id = ?');
                $st->execute([$activo, $ahora, $id]);
                return $st->rowCount() > 0 || gtcat_pieza($pdo, $id) ? ['ok' => true, 'message' => $activo ? 'Pieza reactivada.' : 'Pieza desactivada: ya no aparece al añadir piezas ni en los pedidos.'] : ['ok' => false, 'error' => 'La pieza ya no existe.'];

            case 'cat_eliminar':
                $id = (int) ($post['id'] ?? 0);
                $pz = gtcat_pieza($pdo, $id);
                if ($pz === null) {
                    return ['ok' => false, 'error' => 'La pieza ya no existe.'];
                }
                foreach ([
                    'SELECT COUNT(*) FROM mod_gt_alm_movimientos WHERE pieza_id = ?',
                    'SELECT COUNT(*) FROM mod_gt_parts_used WHERE cat_pieza_id = ? OR alm_pieza_id = ?',
                    'SELECT COUNT(*) FROM mod_gt_supplier_order_items WHERE cat_pieza_id = ?',
                    'SELECT COUNT(*) FROM mod_gt_cmp_devoluciones WHERE pieza_id = ?',
                ] as $sql) {
                    $st = $pdo->prepare($sql);
                    $st->execute(substr_count($sql, '?') === 2 ? [$id, $id] : [$id]);
                    if ((int) $st->fetchColumn() > 0) {
                        return ['ok' => false, 'error' => 'La pieza tiene historial (movimientos, órdenes o pedidos): desactívala en lugar de borrarla.'];
                    }
                }
                gtinv_tx($pdo, static function () use ($pdo, $id): void {
                    $pdo->prepare('DELETE FROM mod_gt_cat_precios WHERE pieza_id = ?')->execute([$id]);
                    $pdo->prepare('DELETE FROM mod_gt_alm_recuento_lineas WHERE pieza_id = ?')->execute([$id]);
                    $pdo->prepare('DELETE FROM mod_gt_cat_piezas WHERE id = ?')->execute([$id]);
                });
                gtinv_ir_a('gtcat_piezas');
                return ['ok' => true, 'message' => 'Pieza ' . $pz['referencia'] . ' eliminada del catálogo.', 'eliminada' => true];

            case 'cat_precio_guardar':
                $pieza = (int) ($post['pieza_id'] ?? 0);
                $sup = (int) ($post['supplier_id'] ?? 0);
                if (gtcat_pieza($pdo, $pieza) === null || gtcmp_proveedor($pdo, $sup) === null) {
                    return ['ok' => false, 'error' => 'Elige la pieza y el proveedor.'];
                }
                $coste = gtinv_num($post['coste'] ?? '');
                if ($coste === null || $coste < 0) {
                    return ['ok' => false, 'error' => 'Indica el coste de compra en este proveedor.'];
                }
                $plazo = gtinv_num($post['plazo_dias'] ?? '');
                gtcat_precio_upsert($pdo, $pieza, $sup, $coste, gtinv_null(gtinv_txt($post, 'ref_proveedor', 120)), $plazo !== null ? (int) $plazo : null, gtinv_null(gtinv_txt($post, 'notas', 255)));
                return ['ok' => true, 'message' => 'Tarifa del proveedor guardada.'];

            case 'cat_precio_eliminar':
                $pdo->prepare('DELETE FROM mod_gt_cat_precios WHERE id = ? AND pieza_id = ?')->execute([(int) ($post['precio_id'] ?? 0), (int) ($post['pieza_id'] ?? 0)]);
                return ['ok' => true, 'message' => 'Tarifa eliminada.'];

            case 'cat_importar':
                return gtcat_importar($pdo, $post, $files, $uid);
        }
        return ['ok' => false, 'error' => 'Operación no reconocida.'];
    }
}

if (!function_exists('gtcat_import_columnas')) {
    /** Columna del catálogo => nombres de cabecera aceptados (sin tildes, en minúscula). */
    function gtcat_import_columnas(): array
    {
        return [
            'referencia' => ['referencia', 'ref', 'codigo', 'sku', 'cod'],
            'nombre' => ['nombre', 'descripcion', 'articulo', 'pieza', 'denominacion'],
            'marca' => ['marca', 'fabricante'],
            'familia' => ['familia', 'categoria', 'grupo'],
            'codigo_barras' => ['codigo_barras', 'codigo de barras', 'ean', 'barras'],
            'ref_proveedor' => ['ref_proveedor', 'referencia proveedor', 'ref proveedor', 'referencia_proveedor'],
            'coste' => ['coste', 'costo', 'precio_coste', 'precio coste', 'precio compra', 'compra', 'neto'],
            'pvp' => ['pvp', 'precio', 'precio_venta', 'precio venta', 'venta', 'tarifa'],
            'iva' => ['iva'],
            'unidad' => ['unidad', 'ud', 'unidades'],
            'stock' => ['stock', 'existencias', 'cantidad'],
            'stock_minimo' => ['stock_minimo', 'minimo', 'stock minimo'],
            'stock_maximo' => ['stock_maximo', 'maximo', 'stock maximo'],
            'ubicacion' => ['ubicacion', 'estanteria', 'hueco'],
            'compatibilidad' => ['compatibilidad', 'compatible', 'vehiculos', 'aplicacion'],
            'servicio' => ['servicio', 'es_servicio', 'es servicio', 'tipo', 'mano de obra', 'mano_de_obra'],
        ];
    }
}

if (!function_exists('gtcat_import_norm')) {
    function gtcat_import_norm(string $h): string
    {
        $h = strtolower(trim($h));
        $h = strtr($h, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n', 'Á' => 'a', 'É' => 'e', 'Í' => 'i', 'Ó' => 'o', 'Ú' => 'u', 'Ñ' => 'n', '.' => '', '-' => ' ']);
        return trim(preg_replace('/\s+/', ' ', $h));
    }
}

if (!function_exists('gtcat_importar')) {
    /**
     * Importa o actualiza el catálogo desde CSV (Excel «Guardar como CSV»).
     * Separador ; , o tabulador detectado. Busca por referencia: modo
     * «actualizar» crea las nuevas y actualiza las existentes; «nuevas» solo crea.
     * El stock solo se usa en piezas nuevas (entrada inicial). Con proveedor,
     * el coste queda además como su tarifa.
     */
    function gtcat_importar(PDO $pdo, array $post, array $files, ?int $uid): array
    {
        $texto = '';
        $f = $files['fichero'] ?? null;
        if (is_array($f) && (int) ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK && is_uploaded_file((string) $f['tmp_name'])) {
            if ((int) $f['size'] > 8 * 1024 * 1024) {
                return ['ok' => false, 'error' => 'El fichero supera los 8 MB.'];
            }
            $texto = (string) file_get_contents((string) $f['tmp_name']);
        } elseif (is_array($f) && is_file((string) ($f['tmp_name'] ?? '')) && defined('GT_TEST_UPLOADS')) {
            $texto = (string) file_get_contents((string) $f['tmp_name']);
        }
        if (trim($texto) === '') {
            $texto = (string) ($post['texto'] ?? '');
        }
        $texto = preg_replace('/^\xEF\xBB\xBF/', '', $texto);
        if ($texto !== '' && !preg_match('//u', $texto)) {
            $conv = function_exists('mb_convert_encoding') ? @mb_convert_encoding($texto, 'UTF-8', 'Windows-1252') : @iconv('Windows-1252', 'UTF-8//IGNORE', $texto);
            $texto = is_string($conv) ? $conv : $texto;
        }
        $lineas = preg_split('/\r\n|\r|\n/', trim($texto)) ?: [];
        if (count($lineas) < 2) {
            return ['ok' => false, 'error' => 'Sube un CSV con una fila de cabecera y al menos una pieza.'];
        }
        if (count($lineas) > 5001) {
            return ['ok' => false, 'error' => 'Como mucho 5.000 piezas por importación: divide el fichero.'];
        }
        $cab = $lineas[0];
        $sep = ';';
        $max = -1;
        foreach ([';', ',', "\t", '|'] as $cand) {
            if (substr_count($cab, $cand) > $max) {
                $max = substr_count($cab, $cand);
                $sep = $cand;
            }
        }
        $mapa = [];
        foreach (str_getcsv($cab, $sep, '"', '') as $i => $h) {
            $h = gtcat_import_norm((string) $h);
            foreach (gtcat_import_columnas() as $col => $alias) {
                if (in_array($h, $alias, true) || $h === $col) {
                    $mapa[$col] ??= $i;
                }
            }
        }
        if (!isset($mapa['nombre']) && !isset($mapa['referencia'])) {
            return ['ok' => false, 'error' => 'No encuentro las columnas: la cabecera debe tener al menos «referencia» o «nombre».'];
        }
        $modo = ($post['modo'] ?? 'actualizar') === 'nuevas' ? 'nuevas' : 'actualizar';
        $sup = (int) ($post['supplier_id'] ?? 0);
        if ($sup > 0 && gtcmp_proveedor($pdo, $sup) === null) {
            $sup = 0;
        }
        $n = ['nuevas' => 0, 'actualizadas' => 0, 'omitidas' => 0];
        $errores = [];
        gtinv_tx($pdo, static function () use ($pdo, $lineas, $sep, $mapa, $modo, $sup, $uid, &$n, &$errores): void {
            $ahora = gtinv_now();
            foreach (array_slice($lineas, 1) as $num => $linea) {
                if (trim($linea) === '') {
                    continue;
                }
                $c = str_getcsv($linea, $sep, '"', '');
                $v = static fn (string $k): string => isset($mapa[$k]) ? trim((string) ($c[$mapa[$k]] ?? '')) : '';
                $fila = $num + 2;
                $ref = strtoupper(mb_substr($v('referencia'), 0, 80));
                $nombre = mb_substr($v('nombre'), 0, 190);
                $existe = null;
                if ($ref !== '') {
                    $st = $pdo->prepare('SELECT * FROM mod_gt_cat_piezas WHERE referencia = ?');
                    $st->execute([$ref]);
                    $existe = $st->fetch(PDO::FETCH_ASSOC) ?: null;
                }
                if ($existe === null && $nombre === '') {
                    $errores[] = 'fila ' . $fila . ': sin nombre';
                    continue;
                }
                $datos = [];
                foreach (['marca' => 120, 'familia' => 120, 'codigo_barras' => 64, 'ref_proveedor' => 120, 'ubicacion' => 120, 'compatibilidad' => 2000] as $k => $lon) {
                    if ($v($k) !== '') {
                        $datos[$k] = mb_substr($v($k), 0, $lon);
                    }
                }
                if ($nombre !== '') {
                    $datos['nombre'] = $nombre;
                }
                foreach (['coste', 'pvp', 'iva', 'stock_minimo', 'stock_maximo'] as $k) {
                    if ($v($k) !== '') {
                        $num2 = gtinv_num($v($k));
                        if ($num2 === null || $num2 < 0) {
                            $errores[] = 'fila ' . $fila . ': «' . $k . '» no es un número';
                            continue 2;
                        }
                        $datos[$k] = $num2;
                    }
                }
                $u = strtolower($v('unidad'));
                if ($u !== '') {
                    $u = ['unidad' => 'ud', 'unidades' => 'ud', 'litro' => 'l', 'litros' => 'l', 'lt' => 'l', 'kilo' => 'kg', 'kilos' => 'kg', 'metro' => 'm', 'metros' => 'm', 'juego' => 'jgo'][$u] ?? $u;
                    if (isset(gtcat_unidades()[$u])) {
                        $datos['unidad'] = $u;
                        $datos['decimales'] = gtcat_unidades()[$u][1];
                    }
                }
                if (isset($datos['coste'], $datos['pvp']) && $datos['coste'] > 0) {
                    $datos['margen'] = round(($datos['pvp'] / $datos['coste'] - 1) * 100, 2);
                }
                // Servicio (mano de obra: no lleva existencias). Columna «servicio»/«tipo» si viene;
                // si no, en piezas nuevas se propone con gtcat_parece_servicio() (MO-…, familia, horas).
                $srv = null;
                $srvTxt = gtcat_import_norm($v('servicio'));
                if ($srvTxt !== '') {
                    if (in_array($srvTxt, ['si', 's', '1', 'x', 'true', 'verdadero', 'yes', 'y', 'servicio', 'servicios', 'mano de obra', 'mo', 'trabajo'], true)) {
                        $srv = 1;
                    } elseif (in_array($srvTxt, ['no', 'n', '0', 'false', 'falso', 'producto', 'pieza', 'articulo', 'recambio', 'material'], true)) {
                        $srv = 0;
                    } else {
                        $errores[] = 'fila ' . $fila . ': «servicio» debe ser sí o no';
                        continue;
                    }
                } elseif ($existe === null && gtcat_parece_servicio($ref, $v('familia'), $v('unidad'))) {
                    $srv = 1;
                }
                if ($srv === 1 && $existe !== null && (int) $existe['es_servicio'] === 0 && abs((float) $existe['stock_actual']) > 0.0000001) {
                    $errores[] = 'fila ' . $fila . ': tiene existencias, regulariza el stock a 0 antes de convertirla en servicio';
                    continue;
                }
                if ($srv !== null) {
                    $datos['es_servicio'] = $srv;
                    if ($srv === 1) {
                        $datos['stock_minimo'] = 0;
                        $datos['stock_maximo'] = 0;
                    }
                }
                if ($sup > 0) {
                    $datos['proveedor_id'] ??= ($existe['proveedor_id'] ?? null) ?: $sup;
                }
                if ($existe !== null) {
                    if ($modo === 'nuevas') {
                        $n['omitidas']++;
                        continue;
                    }
                    $datos['updated_at'] = $ahora;
                    $sets = implode(', ', array_map(static fn ($k) => $k . ' = ?', array_keys($datos)));
                    $pdo->prepare('UPDATE mod_gt_cat_piezas SET ' . $sets . ' WHERE id = ?')->execute(array_merge(array_values($datos), [(int) $existe['id']]));
                    $id = (int) $existe['id'];
                    $n['actualizadas']++;
                } else {
                    $datos['referencia'] = $ref !== '' ? $ref : gtcat_siguiente_referencia($pdo);
                    $datos += ['unidad' => 'ud', 'decimales' => 0, 'coste' => 0, 'pvp' => 0, 'iva' => 21, 'created_by' => $uid, 'created_at' => $ahora, 'updated_at' => $ahora];
                    $pdo->prepare('INSERT INTO mod_gt_cat_piezas (' . implode(', ', array_keys($datos)) . ') VALUES (' . implode(', ', array_fill(0, count($datos), '?')) . ')')->execute(array_values($datos));
                    $id = (int) $pdo->lastInsertId();
                    $stock = ($datos['es_servicio'] ?? 0) === 1 ? null : gtinv_num($v('stock'));
                    if ($stock !== null && $stock > 0) {
                        try {
                            gtalm_mover($pdo, $id, $stock, 'entrada', ['nota' => 'Stock inicial importado'], ($datos['coste'] ?? 0) > 0 ? (float) $datos['coste'] : null, $uid);
                        } catch (GtStockException $e) {
                            $errores[] = 'fila ' . $fila . ': ' . $e->getMessage();
                        }
                    }
                    $n['nuevas']++;
                }
                if ($sup > 0 && isset($datos['coste'])) {
                    gtcat_precio_upsert($pdo, $id, $sup, (float) $datos['coste'], $datos['ref_proveedor'] ?? null, null, null, true);
                }
            }
        });
        $msg = 'Importación terminada: ' . $n['nuevas'] . ' nuevas, ' . $n['actualizadas'] . ' actualizadas' . ($n['omitidas'] ? ', ' . $n['omitidas'] . ' ya existían (omitidas)' : '') . '.';
        if ($errores !== []) {
            $msg .= ' ' . count($errores) . ' fila(s) con errores: ' . implode('; ', array_slice($errores, 0, 8)) . (count($errores) > 8 ? '…' : '') . '.';
        }
        return ['ok' => true, 'message' => $msg];
    }
}

/* ------------------------------------------------------------------ */
/* Almacén                                                             */
/* ------------------------------------------------------------------ */

if (!function_exists('gtalm_accion')) {
    function gtalm_accion(string $op, PDO $pdo, array $post, ?int $uid): array
    {
        $ahora = gtinv_now();
        switch ($op) {
            case 'alm_movimiento':
                $pz = gtcat_pieza($pdo, (int) ($post['pieza_id'] ?? 0));
                if ($pz === null) {
                    return ['ok' => false, 'error' => 'Elige la pieza.'];
                }
                $tipo = (string) ($post['tipo'] ?? '');
                $cant = gtinv_num($post['cantidad'] ?? '');
                if (!in_array($tipo, ['entrada', 'salida', 'regularizar'], true) || $cant === null || $cant < 0 || ($tipo !== 'regularizar' && $cant <= 0)) {
                    return ['ok' => false, 'error' => 'Indica el tipo de movimiento y una cantidad válida.'];
                }
                $nota = gtinv_txt($post, 'nota', 255);
                $coste = gtinv_num($post['coste'] ?? '');
                $stock = gtinv_tx($pdo, static function () use ($pdo, $pz, $tipo, $cant, $nota, $coste, $uid): float {
                    return match ($tipo) {
                        'entrada' => gtalm_mover($pdo, (int) $pz['id'], $cant, 'entrada', ['nota' => $nota], $coste !== null && $coste > 0 ? $coste : null, $uid),
                        'salida' => gtalm_mover($pdo, (int) $pz['id'], -$cant, 'salida', ['nota' => $nota], null, $uid),
                        default => gtalm_mover($pdo, (int) $pz['id'], $cant - (float) $pz['stock_actual'], 'ajuste', ['nota' => $nota !== '' ? $nota : 'Regularización a ' . gtinv_cant($cant)], null, $uid, true),
                    };
                });
                return ['ok' => true, 'message' => '«' . $pz['nombre'] . '»: stock actual ' . gtinv_cant($stock) . ' ' . $pz['unidad'] . '.'];

            case 'alm_ajustes':
                $s = gt_settings_get($pdo);
                $s['almacen'] = array_merge(is_array($s['almacen'] ?? null) ? $s['almacen'] : [], [
                    'descontar_montaje' => !empty($post['descontar_montaje']) ? 1 : 0,
                    'permitir_negativo' => !empty($post['permitir_negativo']) ? 1 : 0,
                ]);
                return gt_settings_save($pdo, $s) ? ['ok' => true, 'message' => 'Ajustes del almacén guardados.'] : ['ok' => false, 'error' => 'No se pudieron guardar los ajustes.'];

            case 'alm_recuento_nuevo':
                $familia = gtinv_txt($post, 'familia', 120);
                $abierto = $pdo->query("SELECT codigo FROM mod_gt_alm_recuentos WHERE estado = 'abierto' ORDER BY id DESC LIMIT 1")->fetchColumn();
                if ($abierto) {
                    return ['ok' => false, 'error' => 'Ya hay un recuento abierto (' . $abierto . '): ciérralo o anúlalo antes de empezar otro.'];
                }
                $id = gtinv_tx($pdo, static function () use ($pdo, $familia, $post, $uid, $ahora): int {
                    $n = (int) $pdo->query('SELECT COUNT(*) FROM mod_gt_alm_recuentos')->fetchColumn() + 1;
                    $pdo->prepare("INSERT INTO mod_gt_alm_recuentos (codigo, estado, familia, nota, user_id, created_at) VALUES (?, 'abierto', ?, ?, ?, ?)")
                        ->execute(['INV-' . date('Y') . '-' . str_pad((string) $n, 3, '0', STR_PAD_LEFT), gtinv_null($familia), gtinv_null(gtinv_txt($post, 'nota', 1000)), $uid, $ahora]);
                    $id = (int) $pdo->lastInsertId();
                    $sql = 'INSERT INTO mod_gt_alm_recuento_lineas (recuento_id, pieza_id, teorico) SELECT ?, id, stock_actual FROM mod_gt_cat_piezas WHERE activo = 1 AND es_servicio = 0' . ($familia !== '' ? ' AND familia = ?' : '');
                    $pdo->prepare($sql)->execute($familia !== '' ? [$id, $familia] : [$id]);
                    return $id;
                });
                gtinv_ir_a('gtalm_recuento', ['id' => $id]);
                return ['ok' => true, 'message' => 'Recuento abierto: anota lo que cuentes y ciérralo para regularizar.', 'id' => $id];

            case 'alm_recuento_guardar':
            case 'alm_recuento_cerrar':
                $rec = gtalm_recuento($pdo, (int) ($post['recuento_id'] ?? 0));
                if ($rec === null || $rec['estado'] !== 'abierto') {
                    return ['ok' => false, 'error' => 'El recuento no existe o ya está cerrado.'];
                }
                $contado = is_array($post['contado'] ?? null) ? $post['contado'] : [];
                return gtinv_tx($pdo, static function () use ($pdo, $rec, $contado, $op, $uid, $ahora): array {
                    $up = $pdo->prepare('UPDATE mod_gt_alm_recuento_lineas SET contado = ? WHERE id = ? AND recuento_id = ?');
                    foreach ($rec['lineas'] as $l) {
                        if (!array_key_exists((string) $l['id'], $contado)) {
                            continue;
                        }
                        $v = gtinv_num($contado[(string) $l['id']]);
                        if ($v !== null && $v < 0) {
                            throw new GtStockException('«' . $l['nombre'] . '»: el recuento no puede ser negativo.');
                        }
                        $up->execute([$v, (int) $l['id'], (int) $rec['id']]);
                    }
                    if ($op === 'alm_recuento_guardar') {
                        return ['ok' => true, 'message' => 'Recuento guardado. Puedes seguir contando o cerrarlo.'];
                    }
                    $rec2 = gtalm_recuento($pdo, (int) $rec['id']);
                    $ajustadas = 0;
                    $valor = 0.0;
                    foreach ($rec2['lineas'] as $l) {
                        if ($l['contado'] === null) {
                            continue;
                        }
                        // Se aplica la diferencia con la foto del recuento: los movimientos
                        // hechos mientras se contaba se conservan.
                        $dif = round((float) $l['contado'] - (float) $l['teorico'], 3);
                        if (abs($dif) > 0.0000001) {
                            gtalm_mover($pdo, (int) $l['pieza_id'], $dif, 'inventario', ['recuento_id' => (int) $rec['id'], 'nota' => $rec['codigo'] . ': teórico ' . gtinv_cant($l['teorico']) . ', contado ' . gtinv_cant($l['contado'])], null, $uid, true);
                            $ajustadas++;
                            $valor += $dif * (float) $l['coste_medio'];
                        }
                    }
                    $pdo->prepare("UPDATE mod_gt_alm_recuentos SET estado = 'cerrado', cerrado_at = ?, cerrado_by = ? WHERE id = ?")->execute([$ahora, $uid, (int) $rec['id']]);
                    return ['ok' => true, 'message' => 'Recuento ' . $rec['codigo'] . ' cerrado: ' . $ajustadas . ' pieza(s) regularizada(s), diferencia de valor ' . gtinv_dinero($valor) . '.'];
                });

            case 'alm_recuento_anular':
                $st = $pdo->prepare("UPDATE mod_gt_alm_recuentos SET estado = 'anulado', cerrado_at = ?, cerrado_by = ? WHERE id = ? AND estado = 'abierto'");
                $st->execute([$ahora, $uid, (int) ($post['recuento_id'] ?? 0)]);
                return $st->rowCount() > 0 ? ['ok' => true, 'message' => 'Recuento anulado sin tocar el stock.'] : ['ok' => false, 'error' => 'El recuento no está abierto.'];
        }
        return ['ok' => false, 'error' => 'Operación no reconocida.'];
    }
}

/* ------------------------------------------------------------------ */
/* Compras                                                             */
/* ------------------------------------------------------------------ */

if (!function_exists('gtcmp_revertir_piezas_orden')) {
    /** Las piezas de órdenes de un pedido que se cancela vuelven a «Pendiente de pedir». */
    function gtcmp_revertir_piezas_orden(PDO $pdo, array $partIds): void
    {
        $partIds = array_values(array_filter(array_map('intval', $partIds)));
        if ($partIds === []) {
            return;
        }
        $pdo->prepare("UPDATE mod_gt_parts_used SET supply_status = 'to_order' WHERE supply_status = 'ordered' AND id IN (" . implode(',', array_fill(0, count($partIds), '?')) . ')')->execute($partIds);
    }
}

if (!function_exists('gtcmp_accion')) {
    function gtcmp_accion(string $op, PDO $pdo, array $post, ?int $uid, array &$avisar): array
    {
        $ahora = gtinv_now();
        if ($op === 'cmp_proveedor_guardar') {
            return gtcmp_proveedor_guardar($pdo, $post);
        }
        if (str_starts_with($op, 'cmp_devolucion')) {
            return gtcmp_devolucion_accion($op, $pdo, $post, $uid);
        }
        if ($op === 'cmp_pedido_nuevo' || $op === 'cmp_reposicion') {
            $prov = gtcmp_proveedor($pdo, (int) ($post['supplier_id'] ?? 0));
            if ($prov === null) {
                return ['ok' => false, 'error' => 'Elige el proveedor.'];
            }
            $lineas = [];
            if ($op === 'cmp_reposicion') {
                $sel = array_map('intval', is_array($post['sel'] ?? null) ? $post['sel'] : []);
                $cant = is_array($post['cantidad'] ?? null) ? $post['cantidad'] : [];
                foreach ($sel as $pid) {
                    $pz = gtcat_pieza($pdo, $pid);
                    $q = gtinv_num($cant[(string) $pid] ?? '');
                    if ($pz !== null && $q !== null && $q > 0) {
                        $lineas[] = [$pz, $q];
                    }
                }
                if ($lineas === []) {
                    return ['ok' => false, 'error' => 'Marca al menos una pieza con cantidad para reponer.'];
                }
            }
            $id = gtinv_tx($pdo, static function () use ($pdo, $prov, $post, $lineas, $uid, $ahora, $op): int {
                $pdo->prepare("INSERT INTO mod_gt_supplier_orders (supplier_id, supplier_name, public_code, status, notes, total_cost, created_by_user_id, origen, expected_at, updated_at) VALUES (?, ?, ?, 'draft', ?, 0, ?, 'reposicion', ?, ?)")
                    ->execute([(int) $prov['id'], (string) $prov['name'], gtcmp_codigo(), gtinv_null(gtinv_txt($post, 'notas', 2000)), $uid, gtinv_fecha_in((string) ($post['expected_at'] ?? '')), $ahora]);
                $id = (int) $pdo->lastInsertId();
                foreach ($lineas as [$pz, $q]) {
                    gtcmp_linea_insertar($pdo, $id, (int) $prov['id'], $pz, $q, null, null);
                }
                gtcmp_recalcular_total($pdo, $id);
                return $id;
            });
            gtinv_ir_a('gtcmp_pedido', ['id' => $id]);
            return ['ok' => true, 'message' => $op === 'cmp_reposicion' ? 'Pedido de reposición creado en borrador con ' . count($lineas) . ' línea(s). Revísalo y envíalo.' : 'Pedido creado en borrador: añade las líneas y envíalo.', 'id' => $id];
        }

        $p = gtcmp_pedido($pdo, (int) ($post['pedido_id'] ?? 0));
        if ($p === null) {
            return ['ok' => false, 'error' => 'El pedido ya no existe.'];
        }
        $estado = (string) $p['status'];
        $id = (int) $p['id'];
        switch ($op) {
            case 'cmp_pedido_guardar':
                if (!in_array($estado, ['draft', 'sent', 'partial'], true)) {
                    return ['ok' => false, 'error' => 'Un pedido ' . mb_strtolower(gtcmp_estado($estado)[0]) . ' ya no se edita.'];
                }
                $pdo->prepare('UPDATE mod_gt_supplier_orders SET notes = ?, expected_at = ?, updated_at = ? WHERE id = ?')
                    ->execute([gtinv_null(gtinv_txt($post, 'notas', 2000)), gtinv_fecha_in((string) ($post['expected_at'] ?? '')), $ahora, $id]);
                return ['ok' => true, 'message' => 'Pedido guardado.'];

            case 'cmp_linea_guardar':
                if ($estado !== 'draft') {
                    return ['ok' => false, 'error' => 'Solo se cambian las líneas de un pedido en borrador.'];
                }
                $q = gtinv_num($post['cantidad'] ?? '');
                if ($q === null || $q <= 0) {
                    return ['ok' => false, 'error' => 'Indica una cantidad mayor que cero.'];
                }
                $coste = gtinv_num($post['coste'] ?? '');
                $refProv = gtinv_null(gtinv_txt($post, 'supplier_reference', 120));
                $itemId = (int) ($post['item_id'] ?? 0);
                gtinv_tx($pdo, static function () use ($pdo, $p, $id, $itemId, $q, $coste, $refProv, $post): void {
                    if ($itemId > 0) {
                        $pdo->prepare('UPDATE mod_gt_supplier_order_items SET quantity = ?, unit_cost = COALESCE(?, unit_cost), supplier_reference = ? WHERE id = ? AND supplier_order_id = ?')
                            ->execute([$q, $coste, $refProv, $itemId, $id]);
                    } else {
                        $pz = gtcat_pieza($pdo, (int) ($post['pieza_id'] ?? 0));
                        $desc = gtinv_txt($post, 'descripcion');
                        if ($pz === null && $desc === '') {
                            throw new GtStockException('Elige una pieza del catálogo o escribe la descripción.');
                        }
                        if ($pz !== null && (int) $pz['es_servicio'] === 1) {
                            throw new GtStockException('«' . $pz['nombre'] . '» es un servicio: no se compra a proveedor.');
                        }
                        gtcmp_linea_insertar($pdo, $id, (int) $p['supplier_id'], $pz, $q, $coste, $refProv, $desc);
                    }
                    gtcmp_recalcular_total($pdo, $id);
                });
                return ['ok' => true, 'message' => $itemId > 0 ? 'Línea actualizada.' : 'Línea añadida.'];

            case 'cmp_linea_eliminar':
                if ($estado !== 'draft') {
                    return ['ok' => false, 'error' => 'Solo se quitan líneas de un pedido en borrador.'];
                }
                $itemId = (int) ($post['item_id'] ?? 0);
                gtinv_tx($pdo, static function () use ($pdo, $id, $itemId): void {
                    $st = $pdo->prepare('SELECT part_id FROM mod_gt_supplier_order_items WHERE id = ? AND supplier_order_id = ?');
                    $st->execute([$itemId, $id]);
                    gtcmp_revertir_piezas_orden($pdo, [(int) $st->fetchColumn()]);
                    $pdo->prepare('DELETE FROM mod_gt_supplier_order_items WHERE id = ? AND supplier_order_id = ?')->execute([$itemId, $id]);
                    gtcmp_recalcular_total($pdo, $id);
                });
                return ['ok' => true, 'message' => 'Línea quitada del pedido.'];

            case 'cmp_enviar':
                if ($estado !== 'draft') {
                    return ['ok' => false, 'error' => 'El pedido ya estaba enviado.'];
                }
                if ($p['lineas'] === []) {
                    return ['ok' => false, 'error' => 'El pedido no tiene líneas.'];
                }
                gtinv_tx($pdo, static function () use ($pdo, $p, $id, $ahora): void {
                    $pdo->prepare("UPDATE mod_gt_supplier_orders SET status = 'sent', sent_at = ?, updated_at = ? WHERE id = ?")->execute([$ahora, $ahora, $id]);
                    $pdo->prepare("UPDATE mod_gt_supplier_order_items SET supply_status = 'ordered' WHERE supplier_order_id = ?")->execute([$id]);
                    $ids = array_values(array_filter(array_map(static fn ($l) => (int) $l['part_id'], $p['lineas'])));
                    if ($ids !== []) {
                        $pdo->prepare("UPDATE mod_gt_parts_used SET supply_status = 'ordered', ordered_at = COALESCE(ordered_at, ?), alm_origen = 'pedido' WHERE supply_status = 'to_order' AND id IN (" . implode(',', array_fill(0, count($ids), '?')) . ')')
                            ->execute(array_merge([$ahora], $ids));
                    }
                });
                $msg = 'Pedido ' . $p['public_code'] . ' marcado como enviado.';
                if (!empty($post['email'])) {
                    $r = gtcmp_enviar_email($pdo, gtcmp_pedido($pdo, $id));
                    if ($r['ok']) {
                        $pdo->prepare('UPDATE mod_gt_supplier_orders SET email_enviado_at = ? WHERE id = ?')->execute([$ahora, $id]);
                        $msg .= ' Email enviado al proveedor.';
                    } else {
                        $msg .= ' Pero el email no salió: ' . $r['error'];
                    }
                }
                return ['ok' => true, 'message' => $msg];

            case 'cmp_email':
                if (!in_array($estado, ['sent', 'partial'], true)) {
                    return ['ok' => false, 'error' => 'Envía primero el pedido.'];
                }
                $r = gtcmp_enviar_email($pdo, $p);
                if (!$r['ok']) {
                    return $r;
                }
                $pdo->prepare('UPDATE mod_gt_supplier_orders SET email_enviado_at = ? WHERE id = ?')->execute([$ahora, $id]);
                return ['ok' => true, 'message' => 'Pedido enviado por email a ' . $p['proveedor_email'] . '.'];

            case 'cmp_recibir':
                if (!in_array($estado, ['draft', 'sent', 'partial'], true)) {
                    return ['ok' => false, 'error' => 'Este pedido no admite recepciones (' . mb_strtolower(gtcmp_estado($estado)[0]) . ').'];
                }
                $cant = is_array($post['recibir'] ?? null) ? $post['recibir'] : [];
                $albaran = gtinv_txt($post, 'albaran', 80);
                $fecha = gtinv_fecha_in((string) ($post['fecha'] ?? '')) ?? date('Y-m-d');
                return gtinv_tx($pdo, static function () use ($pdo, $p, $id, $cant, $albaran, $fecha, $post, $uid, $ahora, &$avisar): array {
                    $pdo->prepare('INSERT INTO mod_gt_cmp_recepciones (pedido_id, albaran, fecha, nota, user_id, created_at) VALUES (?, ?, ?, ?, ?, ?)')
                        ->execute([$id, gtinv_null($albaran), $fecha, gtinv_null(gtinv_txt($post, 'nota', 255)), $uid, $ahora]);
                    $recId = (int) $pdo->lastInsertId();
                    $total = 0.0;
                    $completo = true;
                    foreach ($p['lineas'] as $l) {
                        $pend = max(0.0, (float) $l['quantity'] - (float) $l['cantidad_recibida']);
                        $q = gtinv_num($cant[(string) $l['id']] ?? '') ?? 0.0;
                        $q = min(max(0.0, $q), $pend);
                        if ($q > 0.0000001) {
                            $total += $q;
                            $pdo->prepare('INSERT INTO mod_gt_cmp_recepcion_lineas (recepcion_id, item_id, cantidad) VALUES (?, ?, ?)')->execute([$recId, (int) $l['id'], $q]);
                            $nuevo = (float) $l['cantidad_recibida'] + $q;
                            $lleno = $nuevo + 0.0000001 >= (float) $l['quantity'];
                            $pdo->prepare('UPDATE mod_gt_supplier_order_items SET cantidad_recibida = ?, supply_status = ? WHERE id = ?')->execute([$nuevo, $lleno ? 'received' : 'ordered', (int) $l['id']]);
                            $pieza = (int) ($l['cat_pieza_id'] ?? 0);
                            $ref = ['pedido_id' => $id, 'recepcion_id' => $recId, 'nota' => $p['public_code'] . ($albaran !== '' ? ' · albarán ' . $albaran : '')];
                            if ((int) $l['part_id'] === 0 && $pieza > 0 && (int) ($l['es_servicio'] ?? 0) === 0) {
                                // Reposición: entra al almacén al coste del pedido.
                                gtalm_mover($pdo, $pieza, $q, 'recepcion', $ref, (float) $l['unit_cost'] > 0 ? (float) $l['unit_cost'] : null, $uid);
                            } elseif ($pieza > 0 && (float) $l['unit_cost'] > 0) {
                                $pdo->prepare('UPDATE mod_gt_cat_piezas SET ultimo_coste = ? WHERE id = ?')->execute([(float) $l['unit_cost'], $pieza]);
                            }
                            if ($pieza > 0 && (int) $p['supplier_id'] > 0 && (float) $l['unit_cost'] > 0) {
                                gtcat_precio_upsert($pdo, $pieza, (int) $p['supplier_id'], (float) $l['unit_cost'], gtinv_null((string) ($l['supplier_reference'] ?? '')), null, null, true);
                            }
                            if ((int) $l['part_id'] > 0 && $lleno) {
                                // Pieza pedida para una orden: llega y queda «Recibida» en esa orden.
                                $st = $pdo->prepare("UPDATE mod_gt_parts_used SET supply_status = 'received', received_at = COALESCE(received_at, ?), alm_origen = 'pedido', cat_pieza_id = COALESCE(cat_pieza_id, ?) WHERE id = ? AND supply_status IN ('to_order', 'ordered')");
                                $st->execute([$ahora, $pieza ?: null, (int) $l['part_id']]);
                                if ($st->rowCount() > 0) {
                                    $pdo->prepare("INSERT INTO mod_gt_work_order_events (work_order_id, event_type, title, description, is_public, created_by_user_id) VALUES (?, 'parts', 'Pieza recibida del proveedor', ?, 0, ?)")
                                        ->execute([(int) $l['work_order_id'], (string) $l['part_name'] . ' · ' . $p['public_code'] . ($albaran !== '' ? ' · albarán ' . $albaran : ''), $uid]);
                                    $avisar[] = [(int) $l['work_order_id'], (string) $l['part_name']];
                                }
                            }
                            $pend -= $q;
                        }
                        if ($pend > 0.0000001) {
                            $completo = false;
                        }
                    }
                    if ($total <= 0) {
                        throw new GtStockException('Indica la cantidad recibida de al menos una línea.');
                    }
                    $pdo->prepare('UPDATE mod_gt_supplier_orders SET status = ?, sent_at = COALESCE(sent_at, ?), received_at = ?, updated_at = ? WHERE id = ?')
                        ->execute([$completo ? 'received' : 'partial', $ahora, $completo ? $ahora : null, $ahora, $id]);
                    return ['ok' => true, 'message' => 'Recepción registrada' . ($albaran !== '' ? ' (albarán ' . $albaran . ')' : '') . ': ' . gtinv_cant($total) . ' unidad(es). ' . ($completo ? 'Pedido recibido completo.' : 'Quedan unidades pendientes.')];
                });

            case 'cmp_cancelar':
            case 'cmp_eliminar':
                if (!in_array($estado, $op === 'cmp_eliminar' ? ['draft'] : ['draft', 'sent'], true) || $p['recepciones'] !== []) {
                    return ['ok' => false, 'error' => $op === 'cmp_eliminar' ? 'Solo se borran pedidos en borrador sin recepciones.' : 'Solo se cancelan pedidos sin ninguna recepción.'];
                }
                gtinv_tx($pdo, static function () use ($pdo, $p, $id, $op, $ahora): void {
                    gtcmp_revertir_piezas_orden($pdo, array_map(static fn ($l) => (int) $l['part_id'], $p['lineas']));
                    if ($op === 'cmp_eliminar') {
                        $pdo->prepare('DELETE FROM mod_gt_supplier_order_items WHERE supplier_order_id = ?')->execute([$id]);
                        $pdo->prepare('DELETE FROM mod_gt_supplier_orders WHERE id = ?')->execute([$id]);
                    } else {
                        $pdo->prepare("UPDATE mod_gt_supplier_orders SET status = 'cancelled', cancelled_at = ?, updated_at = ? WHERE id = ?")->execute([$ahora, $ahora, $id]);
                    }
                });
                if ($op === 'cmp_eliminar') {
                    gtinv_ir_a('gtcmp_pedidos');
                }
                return ['ok' => true, 'message' => $op === 'cmp_eliminar' ? 'Pedido ' . $p['public_code'] . ' borrado.' : 'Pedido cancelado. Las piezas de órdenes vuelven a «Pendiente de pedir».', 'eliminado' => $op === 'cmp_eliminar'];

            case 'cmp_factura':
                if ($estado === 'cancelled') {
                    return ['ok' => false, 'error' => 'El pedido está cancelado.'];
                }
                $num = gtinv_txt($post, 'factura_numero', 80);
                $imp = gtinv_num($post['factura_importe'] ?? '');
                if ($num === '' || $imp === null) {
                    return ['ok' => false, 'error' => 'Indica el número y el importe de la factura del proveedor.'];
                }
                $pdo->prepare('UPDATE mod_gt_supplier_orders SET factura_numero = ?, factura_fecha = ?, factura_importe = ?, factura_notas = ?, updated_at = ? WHERE id = ?')
                    ->execute([$num, gtinv_fecha_in((string) ($post['factura_fecha'] ?? '')) ?? date('Y-m-d'), round($imp, 2), gtinv_null(gtinv_txt($post, 'factura_notas', 2000)), $ahora, $id]);
                $dif = round($imp - (float) $p['total_cost'], 2);
                return ['ok' => true, 'message' => 'Factura ' . $num . ' registrada.' . (abs($dif) >= 0.01 ? ' Diferencia con el pedido: ' . gtinv_dinero($dif) . '.' : ' Coincide con el pedido.')];
        }
        return ['ok' => false, 'error' => 'Operación no reconocida.'];
    }
}

if (!function_exists('gtcmp_linea_insertar')) {
    /** Línea de reposición (sin orden) en un pedido, con el coste y la referencia del proveedor. */
    function gtcmp_linea_insertar(PDO $pdo, int $pedidoId, int $supplierId, ?array $pz, float $q, ?float $coste, ?string $refProv, string $desc = ''): void
    {
        $ref = $refProv;
        if ($pz !== null) {
            $dec = (int) $pz['decimales'];
            if (abs(round($q, $dec) - $q) > 0.0000001) {
                throw new GtStockException('«' . $pz['nombre'] . '» se pide en ' . ($dec === 0 ? 'unidades enteras.' : 'como mucho ' . $dec . ' decimales.'));
            }
            $coste ??= gtcat_coste_referencia($pdo, $pz, $supplierId);
            if ($ref === null) {
                $st = $pdo->prepare('SELECT ref_proveedor FROM mod_gt_cat_precios WHERE pieza_id = ? AND supplier_id = ?');
                $st->execute([(int) $pz['id'], $supplierId]);
                $ref = gtinv_null((string) ($st->fetchColumn() ?: '')) ?? gtinv_null((string) ($pz['ref_proveedor'] ?? ''));
            }
        }
        $pdo->prepare("INSERT INTO mod_gt_supplier_order_items (supplier_order_id, work_order_id, part_id, part_name, quantity, unit_cost, supplier_reference, supply_status, line_total, cat_pieza_id, cantidad_recibida) VALUES (?, 0, 0, ?, ?, ?, ?, 'to_order', ?, ?, 0)")
            ->execute([$pedidoId, $pz !== null ? (string) $pz['nombre'] : $desc, $q, (float) $coste, $ref, $q * (float) $coste, $pz !== null ? (int) $pz['id'] : null]);
    }
}

if (!function_exists('gtcmp_proveedor_guardar')) {
    function gtcmp_proveedor_guardar(PDO $pdo, array $post): array
    {
        $id = (int) ($post['id'] ?? 0);
        $nombre = gtinv_txt($post, 'name', 180);
        if ($nombre === '') {
            return ['ok' => false, 'error' => 'El nombre del proveedor es obligatorio.'];
        }
        $email = gtinv_txt($post, 'email', 190);
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'error' => 'El email del proveedor no es válido.'];
        }
        $plazo = gtinv_num($post['plazo_entrega_dias'] ?? '');
        $v = [
            'name' => $nombre,
            'email' => gtinv_null($email),
            'phone' => gtinv_null(gtinv_txt($post, 'phone', 60)),
            'contact_name' => gtinv_null(gtinv_txt($post, 'contact_name', 120)),
            'notes' => gtinv_null(gtinv_txt($post, 'notes', 2000)),
            'cif' => gtinv_null(strtoupper(gtinv_txt($post, 'cif', 40))),
            'direccion' => gtinv_null(gtinv_txt($post, 'direccion')),
            'cp' => gtinv_null(gtinv_txt($post, 'cp', 12)),
            'ciudad' => gtinv_null(gtinv_txt($post, 'ciudad', 120)),
            'provincia' => gtinv_null(gtinv_txt($post, 'provincia', 120)),
            'web' => gtinv_null(gtinv_txt($post, 'web')),
            'condiciones_pago' => gtinv_null(gtinv_txt($post, 'condiciones_pago')),
            'plazo_entrega_dias' => $plazo !== null ? max(0, (int) $plazo) : null,
            'is_active' => !empty($post['is_active']) ? 1 : 0,
        ];
        if ($id > 0) {
            if (gtcmp_proveedor($pdo, $id) === null) {
                return ['ok' => false, 'error' => 'El proveedor ya no existe.'];
            }
            $pdo->prepare('UPDATE mod_gt_suppliers SET ' . implode(', ', array_map(static fn ($k) => $k . ' = ?', array_keys($v))) . ', updated_at = CURRENT_TIMESTAMP WHERE id = ?')->execute(array_merge(array_values($v), [$id]));
            // El nombre también figura en los pedidos abiertos.
            $pdo->prepare("UPDATE mod_gt_supplier_orders SET supplier_name = ? WHERE supplier_id = ? AND status IN ('draft', 'sent', 'partial')")->execute([$nombre, $id]);
            return ['ok' => true, 'message' => 'Proveedor guardado.'];
        }
        $pdo->prepare('INSERT INTO mod_gt_suppliers (' . implode(', ', array_keys($v)) . ') VALUES (' . implode(', ', array_fill(0, count($v), '?')) . ')')->execute(array_values($v));
        $id = (int) $pdo->lastInsertId();
        gtinv_ir_a('gtcmp_proveedor', ['id' => $id]);
        return ['ok' => true, 'message' => 'Proveedor ' . $nombre . ' creado.', 'id' => $id];
    }
}

if (!function_exists('gtcmp_devolucion_accion')) {
    function gtcmp_devolucion_accion(string $op, PDO $pdo, array $post, ?int $uid): array
    {
        $ahora = gtinv_now();
        if ($op === 'cmp_devolucion_guardar') {
            $prov = gtcmp_proveedor($pdo, (int) ($post['supplier_id'] ?? 0));
            if ($prov === null) {
                return ['ok' => false, 'error' => 'Elige el proveedor al que se devuelve.'];
            }
            $pz = gtcat_pieza($pdo, (int) ($post['pieza_id'] ?? 0));
            $desc = gtinv_txt($post, 'descripcion');
            if ($pz === null && $desc === '') {
                return ['ok' => false, 'error' => 'Elige la pieza del catálogo o describe lo que se devuelve.'];
            }
            $q = gtinv_num($post['cantidad'] ?? '');
            if ($q === null || $q <= 0) {
                return ['ok' => false, 'error' => 'Indica la cantidad que se devuelve.'];
            }
            $motivo = isset(gtcmp_motivos()[$post['motivo'] ?? '']) ? (string) $post['motivo'] : 'garantia';
            $pedido = (int) ($post['pedido_id'] ?? 0);
            if ($pedido > 0) {
                $st = $pdo->prepare('SELECT id FROM mod_gt_supplier_orders WHERE id = ? AND supplier_id = ?');
                $st->execute([$pedido, (int) $prov['id']]);
                $pedido = (int) ($st->fetchColumn() ?: 0);
            }
            $descontar = !empty($post['descontar']) && $pz !== null && (int) $pz['es_servicio'] === 0;
            return gtinv_tx($pdo, static function () use ($pdo, $prov, $pz, $desc, $q, $motivo, $pedido, $descontar, $post, $uid, $ahora): array {
                $codigo = gtcmp_codigo('DEV');
                $pdo->prepare("INSERT INTO mod_gt_cmp_devoluciones (codigo, supplier_id, pedido_id, pieza_id, descripcion, cantidad, motivo, estado, descontado, nota, user_id, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, 'pendiente', 0, ?, ?, ?)")
                    ->execute([$codigo, (int) $prov['id'], $pedido ?: null, $pz !== null ? (int) $pz['id'] : null, $pz !== null ? (string) $pz['nombre'] : $desc, $q, $motivo, gtinv_null(gtinv_txt($post, 'nota', 2000)), $uid, $ahora]);
                $id = (int) $pdo->lastInsertId();
                if ($descontar) {
                    gtalm_mover($pdo, (int) $pz['id'], -$q, 'devolucion_proveedor', ['devolucion_id' => $id, 'pedido_id' => $pedido, 'nota' => $codigo . ' · ' . $prov['name']], null, $uid);
                    $pdo->prepare('UPDATE mod_gt_cmp_devoluciones SET descontado = ? WHERE id = ?')->execute([$q, $id]);
                }
                return ['ok' => true, 'message' => 'Devolución ' . $codigo . ' registrada' . ($descontar ? ' y descontada del almacén' : '') . '.'];
            });
        }
        $st = $pdo->prepare('SELECT * FROM mod_gt_cmp_devoluciones WHERE id = ?');
        $st->execute([(int) ($post['devolucion_id'] ?? 0)]);
        $d = $st->fetch(PDO::FETCH_ASSOC);
        if (!$d) {
            return ['ok' => false, 'error' => 'La devolución ya no existe.'];
        }
        $id = (int) $d['id'];
        $held = (float) $d['descontado'];
        if ($op === 'cmp_devolucion_eliminar') {
            if ($d['estado'] !== 'pendiente') {
                return ['ok' => false, 'error' => 'Solo se borran devoluciones pendientes de enviar.'];
            }
            gtinv_tx($pdo, static function () use ($pdo, $d, $id, $held, $uid): void {
                if ($held > 0 && (int) $d['pieza_id'] > 0) {
                    gtalm_mover($pdo, (int) $d['pieza_id'], $held, 'devolucion_rechazada', ['devolucion_id' => $id, 'nota' => $d['codigo'] . ' anulada'], null, $uid, true);
                }
                $pdo->prepare('DELETE FROM mod_gt_cmp_devoluciones WHERE id = ?')->execute([$id]);
            });
            return ['ok' => true, 'message' => 'Devolución ' . $d['codigo'] . ' borrada' . ($held > 0 ? '; la pieza vuelve al almacén' : '') . '.'];
        }
        if ($op === 'cmp_devolucion_estado') {
            $nuevo = (string) ($post['estado'] ?? '');
            $validos = ['pendiente' => ['enviada', 'abonada', 'rechazada'], 'enviada' => ['abonada', 'rechazada']];
            if (!in_array($nuevo, $validos[$d['estado']] ?? [], true)) {
                return ['ok' => false, 'error' => 'Esa devolución ya está cerrada o el cambio no es válido.'];
            }
            $abono = $nuevo === 'abonada' ? gtinv_num($post['importe_abono'] ?? '') : null;
            gtinv_tx($pdo, static function () use ($pdo, $d, $id, $held, $nuevo, $abono, $uid, $ahora): void {
                if ($nuevo === 'rechazada' && $held > 0 && (int) $d['pieza_id'] > 0) {
                    // El proveedor no la acepta: la pieza vuelve a nuestro almacén.
                    gtalm_mover($pdo, (int) $d['pieza_id'], $held, 'devolucion_rechazada', ['devolucion_id' => $id, 'nota' => $d['codigo'] . ' rechazada por el proveedor'], null, $uid, true);
                    $pdo->prepare('UPDATE mod_gt_cmp_devoluciones SET descontado = 0 WHERE id = ?')->execute([$id]);
                }
                $pdo->prepare('UPDATE mod_gt_cmp_devoluciones SET estado = ?, importe_abono = COALESCE(?, importe_abono), enviada_at = CASE WHEN ? = \'enviada\' THEN ? ELSE enviada_at END, resuelta_at = CASE WHEN ? IN (\'abonada\', \'rechazada\') THEN ? ELSE resuelta_at END WHERE id = ?')
                    ->execute([$nuevo, $abono !== null ? round($abono, 2) : null, $nuevo, $ahora, $nuevo, $ahora, $id]);
            });
            return ['ok' => true, 'message' => 'Devolución ' . $d['codigo'] . ': ' . mb_strtolower(gtcmp_estados_devolucion()[$nuevo][0]) . '.'];
        }
        return ['ok' => false, 'error' => 'Operación no reconocida.'];
    }
}
