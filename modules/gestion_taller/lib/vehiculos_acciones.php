<?php
/**
 * Escrituras de la sección «Vehículos» (ficha e historial). Cada fichero
 * `actions/gtv_*.php` pasa el guard del módulo y llama a gtv_accion('<op>').
 * Nunca imprimen nada: devuelven {ok, message|error}.
 */

require_once __DIR__ . '/vehiculos.php';

if (!function_exists('gtv_txt')) {
    function gtv_txt(array $d, string $k, int $max = 190): string
    {
        return mb_substr(trim((string) ($d[$k] ?? '')), 0, $max);
    }
}

if (!function_exists('gtv_valor_campo')) {
    /** Normaliza el valor de un campo de la ficha según su tipo de control. */
    function gtv_valor_campo(string $control, $raw)
    {
        $raw = trim((string) $raw);
        if ($control === 'bool') {
            return $raw !== '' && $raw !== '0' ? 1 : null;
        }
        if ($raw === '') {
            return null;
        }
        if ($control === 'int') {
            $n = preg_replace('/[^\d]/', '', $raw);
            return $n === '' ? null : (int) $n;
        }
        if ($control === 'dec') {
            $n = str_replace(',', '.', preg_replace('/[^\d,\.]/', '', $raw));
            return is_numeric($n) ? round((float) $n, 2) : null;
        }
        if ($control === 'date') {
            $ts = strtotime(str_replace('/', '-', $raw));
            return $ts ? date('Y-m-d', $ts) : null;
        }
        if (str_starts_with($control, 'select:')) {
            return array_key_exists($raw, gtv_opciones(substr($control, 7))) ? $raw : null;
        }
        return mb_substr($raw, 0, $control === 'textarea' ? 4000 : 190);
    }
}

if (!function_exists('gtv_ir_a_ficha')) {
    /**
     * Tras guardar, lleva a la ficha sin pasar por el Dashboard (patrón HX-Location de flota).
     * `$GLOBALS['gtv_sin_redireccion'] = true` la desactiva (alta desde la lista de espera).
     */
    function gtv_ir_a_ficha(int $id, string $tab = 'resumen'): void
    {
        if (!empty($GLOBALS['gtv_sin_redireccion']) || headers_sent() || empty($_SERVER['HTTP_HX_REQUEST'])) {
            return;
        }
        header('HX-Location: ' . json_encode([
            'path' => 'router.php?view=gtv_ficha&id=' . $id . '&tab=' . $tab,
            'target' => '#main-content',
            'swap' => 'innerHTML',
        ]));
        header('HX-Push-Url: admin.php?view=gtv_ficha&id=' . $id . '&tab=' . $tab);
    }
}

if (!function_exists('gtv_accion')) {
    function gtv_accion(string $op, PDO $pdo, array $post, array $files, ?int $uid): array
    {
        gtv_ensure_schema($pdo);
        $uid = $uid ?: null;
        $ahora = gtv_now();
        try {
            if ($op === 'veh_guardar') {
                return gtv_guardar($pdo, $post, $uid);
            }
            if ($op === 'trab_guardar' || $op === 'trab_eliminar') {
                return gtv_trabajo_guardar($pdo, $op, $post, $uid);
            }

            $id = (int) ($post['vehicle_id'] ?? 0);
            $v = $id > 0 ? gtv_vehiculo($pdo, $id) : null;
            if ($v === null) {
                return ['ok' => false, 'error' => 'No se encontró el vehículo.'];
            }

            switch ($op) {
                case 'veh_propietario':
                    $nuevo = (int) ($post['client_id'] ?? 0);
                    $c = $pdo->prepare('SELECT name FROM clients WHERE id = ?');
                    $c->execute([$nuevo]);
                    $nombre = $c->fetchColumn();
                    if ($nombre === false) {
                        return ['ok' => false, 'error' => 'Elige el nuevo propietario.'];
                    }
                    if ($nuevo === (int) $v['client_id']) {
                        return ['ok' => false, 'error' => 'Ese cliente ya es el propietario actual.'];
                    }
                    $fecha = gtv_valor_campo('date', $post['fecha'] ?? '') ?? date('Y-m-d');
                    $motivo = gtv_txt($post, 'motivo', 255);
                    gtv_propietarios($pdo, $v);
                    $pdo->beginTransaction();
                    $pdo->prepare('UPDATE mod_gt_veh_propietarios SET hasta = ? WHERE vehicle_id = ? AND hasta IS NULL')->execute([$fecha, $id]);
                    $pdo->prepare('INSERT INTO mod_gt_veh_propietarios (vehicle_id, client_id, desde, motivo, user_id, created_at) VALUES (?, ?, ?, ?, ?, ?)')
                        ->execute([$id, $nuevo, $fecha, $motivo !== '' ? $motivo : 'Cambio de propietario', $uid, $ahora]);
                    $pdo->prepare('UPDATE mod_gt_vehicles SET client_id = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?')->execute([$nuevo, $id]);
                    gtv_actividad_add($pdo, $id, 'propietario', 'Cambio de propietario', [['campo' => 'Propietario', 'antes' => (string) ($v['client_name'] ?? ''), 'despues' => (string) $nombre]], $uid);
                    $pdo->commit();
                    $abiertas = $pdo->prepare("SELECT COUNT(*) FROM mod_gt_work_orders WHERE vehicle_id = ? AND status <> 'entregado'");
                    $abiertas->execute([$id]);
                    return ['ok' => true, 'message' => 'Nuevo propietario: ' . $nombre . '. Las órdenes anteriores conservan su cliente.'
                        . ((int) $abiertas->fetchColumn() > 0 ? ' Ojo: hay una orden abierta a nombre del propietario anterior.' : '')];

                case 'veh_conductor_guardar':
                    $nombre = gtv_txt($post, 'nombre', 160);
                    if ($nombre === '') {
                        return ['ok' => false, 'error' => 'Indica el nombre del conductor.'];
                    }
                    $pdo->prepare('INSERT INTO mod_gt_veh_conductores (vehicle_id, nombre, telefono, documento, notas, user_id, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)')
                        ->execute([$id, $nombre, gtv_txt($post, 'telefono', 40) ?: null, gtv_txt($post, 'documento', 40) ?: null, gtv_txt($post, 'notas', 255) ?: null, $uid, $ahora]);
                    gtv_actividad_add($pdo, $id, 'conductor', 'Conductor autorizado añadido: ' . $nombre, [], $uid);
                    return ['ok' => true, 'message' => 'Conductor autorizado añadido.'];

                case 'veh_conductor_eliminar':
                    $pdo->prepare('DELETE FROM mod_gt_veh_conductores WHERE id = ? AND vehicle_id = ?')->execute([(int) ($post['conductor_id'] ?? 0), $id]);
                    gtv_actividad_add($pdo, $id, 'conductor', 'Conductor autorizado retirado', [], $uid);
                    return ['ok' => true, 'message' => 'Conductor retirado.'];

                case 'veh_km_registrar':
                    $km = (int) preg_replace('/[^\d]/', '', (string) ($post['km'] ?? ''));
                    if ($km <= 0) {
                        return ['ok' => false, 'error' => 'Indica los kilómetros.'];
                    }
                    $fecha = gtv_valor_campo('date', $post['fecha'] ?? '');
                    $aviso = gtv_km_registrar($pdo, $id, null, $km, 'manual', $uid, $fecha !== null ? $fecha . ' 12:00:00' : null);
                    $nota = gtv_txt($post, 'nota', 255);
                    if ($nota !== '') {
                        $pdo->prepare('UPDATE mod_gt_veh_km SET nota = ? WHERE id = (SELECT MAX(id) FROM mod_gt_veh_km WHERE vehicle_id = ?)')->execute([$nota, $id]);
                    }
                    gtv_actividad_add($pdo, $id, 'km', 'Lectura de ' . gtv_km($km), [], $uid);
                    return ['ok' => true, 'message' => 'Lectura registrada.' . ($aviso !== '' ? ' ' . $aviso : '')];

                case 'veh_documento_subir':
                    return gtv_subir_documento($pdo, $id, $files['documento'] ?? null, $post, $uid);

                case 'veh_documento_eliminar':
                    $d = $pdo->prepare('SELECT * FROM mod_gt_veh_documentos WHERE id = ? AND vehicle_id = ?');
                    $d->execute([(int) ($post['documento_id'] ?? 0), $id]);
                    $doc = $d->fetch(PDO::FETCH_ASSOC);
                    if (!is_array($doc)) {
                        return ['ok' => false, 'error' => 'El documento no pertenece a este vehículo.'];
                    }
                    $pdo->prepare('DELETE FROM mod_gt_veh_documentos WHERE id = ?')->execute([(int) $doc['id']]);
                    gtv_borrar_fichero((string) $doc['ruta']);
                    gtv_actividad_add($pdo, $id, 'documento', 'Documento eliminado: ' . (string) $doc['nombre'], [], $uid);
                    return ['ok' => true, 'message' => 'Documento eliminado.'];

                case 'veh_reco_guardar':
                    $desc = gtv_txt($post, 'descripcion', 255);
                    if ($desc === '') {
                        return ['ok' => false, 'error' => 'Describe el trabajo recomendado.'];
                    }
                    $urg = (string) ($post['urgencia'] ?? 'programada');
                    if (!isset(gtv_urgencias()[$urg])) {
                        $urg = 'programada';
                    }
                    $orden = (int) ($post['work_order_id'] ?? 0);
                    if ($orden > 0) {
                        $chk = $pdo->prepare('SELECT COUNT(*) FROM mod_gt_work_orders WHERE id = ? AND vehicle_id = ?');
                        $chk->execute([$orden, $id]);
                        $orden = (int) $chk->fetchColumn() > 0 ? $orden : 0;
                    }
                    $km = (int) preg_replace('/[^\d]/', '', (string) ($post['plazo_km'] ?? ''));
                    $pdo->prepare('INSERT INTO mod_gt_veh_recomendaciones (vehicle_id, work_order_id, descripcion, detalle, urgencia, plazo_fecha, plazo_km, estado, user_id, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                        ->execute([$id, $orden ?: null, $desc, gtv_txt($post, 'detalle', 2000) ?: null, $urg, gtv_valor_campo('date', $post['plazo_fecha'] ?? ''), $km > 0 ? $km : null, 'pendiente', $uid, $ahora, $ahora]);
                    gtv_actividad_add($pdo, $id, 'recomendacion', 'Recomendación: ' . $desc, [], $uid);
                    return ['ok' => true, 'message' => 'Recomendación registrada.'];

                case 'veh_reco_estado':
                    $estado = (string) ($post['estado'] ?? '');
                    if (!isset(gtv_reco_estados()[$estado])) {
                        return ['ok' => false, 'error' => 'Estado no válido.'];
                    }
                    $pdo->prepare('UPDATE mod_gt_veh_recomendaciones SET estado = ?, nota_estado = ?, updated_at = ? WHERE id = ? AND vehicle_id = ?')
                        ->execute([$estado, gtv_txt($post, 'nota', 255) ?: null, $ahora, (int) ($post['recomendacion_id'] ?? 0), $id]);
                    return ['ok' => true, 'message' => 'Recomendación: ' . mb_strtolower(gtv_reco_estados()[$estado], 'UTF-8') . '.'];

                case 'trab_aplicar':
                case 'trab_repetir':
                    $abierta = gtv_orden_abierta($pdo, $id);
                    if ($abierta === null) {
                        return ['ok' => false, 'error' => 'El vehículo no tiene ninguna orden abierta. Crea antes la recepción.'];
                    }
                    if ($op === 'trab_aplicar') {
                        $t = array_values(array_filter(gtv_trabajos($pdo), static fn ($x) => (int) $x['id'] === (int) ($post['trabajo_id'] ?? 0)))[0] ?? null;
                        if ($t === null) {
                            return ['ok' => false, 'error' => 'Elige un trabajo habitual.'];
                        }
                        $r = gtv_aplicar_lineas($pdo, (int) $abierta['id'], $t['mano_obra'], $t['piezas'], 'Trabajo habitual «' . $t['nombre'] . '»', $uid);
                        if ($r['ok']) {
                            $pdo->prepare('UPDATE mod_gt_trabajos_tipo SET usos = usos + 1 WHERE id = ?')->execute([(int) $t['id']]);
                        }
                        return $r;
                    }
                    $desde = (int) ($post['desde_orden_id'] ?? 0);
                    [$mo, $pz] = gtv_lineas_de_orden($pdo, $desde, $id);
                    if ($mo === [] && $pz === []) {
                        return ['ok' => false, 'error' => 'Esa visita no tiene trabajos ni piezas que repetir.'];
                    }
                    return gtv_aplicar_lineas($pdo, (int) $abierta['id'], $mo, $pz, 'Repetición de la visita #' . $desde, $uid);

                case 'trab_desde_orden':
                    $desde = (int) ($post['desde_orden_id'] ?? 0);
                    [$mo, $pz] = gtv_lineas_de_orden($pdo, $desde, $id);
                    if ($mo === [] && $pz === []) {
                        return ['ok' => false, 'error' => 'Esa visita no tiene trabajos ni piezas.'];
                    }
                    $nombre = gtv_txt($post, 'nombre', 160);
                    if ($nombre === '') {
                        $nombre = 'Trabajos de la visita #' . $desde;
                    }
                    $pdo->prepare('INSERT INTO mod_gt_trabajos_tipo (nombre, descripcion, tipo_vehiculo, mano_obra_json, piezas_json, usos, activo, user_id, created_at, updated_at) VALUES (?, ?, ?, ?, ?, 0, 1, ?, ?, ?)')
                        ->execute([$nombre, 'Creado desde la orden #' . $desde, (string) $v['tipo'], json_encode($mo, JSON_UNESCAPED_UNICODE), json_encode($pz, JSON_UNESCAPED_UNICODE), $uid, $ahora, $ahora]);
                    return ['ok' => true, 'message' => 'Guardado como trabajo habitual «' . $nombre . '».'];

                case 'veh_eliminar':
                    $n = $pdo->prepare('SELECT COUNT(*) FROM mod_gt_work_orders WHERE vehicle_id = ?');
                    $n->execute([$id]);
                    if ((int) $n->fetchColumn() > 0) {
                        return ['ok' => false, 'error' => 'El vehículo tiene órdenes en su historial: no se puede borrar (se perdería la trazabilidad).'];
                    }
                    foreach (gtv_documentos($pdo, $id) as $doc) {
                        gtv_borrar_fichero((string) $doc['ruta']);
                    }
                    foreach (['mod_gt_veh_historial', 'mod_gt_veh_km', 'mod_gt_veh_documentos', 'mod_gt_veh_conductores', 'mod_gt_veh_propietarios', 'mod_gt_veh_ficha'] as $t) {
                        $pdo->prepare('DELETE FROM ' . $t . ' WHERE vehicle_id = ?')->execute([$id]);
                    }
                    $pdo->prepare('DELETE FROM mod_gt_vehicles WHERE id = ?')->execute([$id]);
                    return ['ok' => true, 'message' => 'Vehículo ' . gtv_identificador($v) . ' eliminado.'];
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('[gestion_taller] gtv_accion ' . $op . ': ' . $e->getMessage());
            return ['ok' => false, 'error' => 'No se pudo completar la operación.'];
        }
        return ['ok' => false, 'error' => 'Operación no reconocida.'];
    }
}

if (!function_exists('gtv_guardar')) {
    /** Alta o edición del vehículo y su ficha técnica, con registro de cambios. */
    function gtv_guardar(PDO $pdo, array $post, ?int $uid): array
    {
        $id = (int) ($post['vehicle_id'] ?? 0);
        $antes = $id > 0 ? gtv_vehiculo($pdo, $id) : null;
        if ($id > 0 && $antes === null) {
            return ['ok' => false, 'error' => 'No se encontró el vehículo.'];
        }
        $tipos = gtv_tipos();
        $tipo = (string) ($post['tipo'] ?? 'turismo');
        if (!isset($tipos[$tipo])) {
            return ['ok' => false, 'error' => 'Elige el tipo de vehículo.'];
        }
        $clientId = (int) ($post['client_id'] ?? ($antes['client_id'] ?? 0));
        if ($antes === null) {
            $c = $pdo->prepare('SELECT id FROM clients WHERE id = ?');
            $c->execute([$clientId]);
            if (!$c->fetchColumn()) {
                return ['ok' => false, 'error' => 'Elige el propietario del vehículo.'];
            }
        }
        $marca = gtv_txt($post, 'brand', 80);
        $modelo = gtv_txt($post, 'model', 120);
        if ($marca === '' && $modelo === '') {
            return ['ok' => false, 'error' => 'Indica al menos la marca o el modelo.'];
        }
        $matricula = gtv_norm_matricula((string) ($post['plate'] ?? ''));
        $vin = strtoupper(gtv_txt($post, 'vin', 40));
        $sinMatricula = $matricula === '' || !empty($post['sin_matricula']);
        if ($tipos[$tipo]['matricula'] && $sinMatricula && empty($post['sin_matricula'])) {
            return ['ok' => false, 'error' => 'La matrícula es obligatoria para un ' . mb_strtolower($tipos[$tipo]['label'], 'UTF-8') . '. Si aún no tiene, marca «Sin matrícula».'];
        }
        if ($sinMatricula && $vin === '' && !$tipos[$tipo]['matricula']) {
            // Una bici o un patinete se identifican por su nº de cuadro / serie.
            return ['ok' => false, 'error' => 'Sin matrícula, indica el nº de bastidor, cuadro o serie para poder identificarlo.'];
        }
        if (!$sinMatricula) {
            $dup = $pdo->prepare('SELECT id FROM mod_gt_vehicles WHERE ' . gtv_sql_norm('plate') . ' = ? AND id <> ? LIMIT 1');
            $dup->execute([$matricula, $id]);
            if ($dup->fetchColumn()) {
                return ['ok' => false, 'error' => 'Ya existe un vehículo con la matrícula ' . $matricula . '.'];
            }
        }
        if ($vin !== '') {
            $dup = $pdo->prepare('SELECT id FROM mod_gt_vehicles WHERE UPPER(vin) = ? AND id <> ? LIMIT 1');
            $dup->execute([$vin, $id]);
            if ($dup->fetchColumn()) {
                return ['ok' => false, 'error' => 'Ya existe un vehículo con el bastidor / nº de serie ' . $vin . '.'];
            }
        }
        $anio = (int) preg_replace('/[^\d]/', '', (string) ($post['model_year'] ?? ''));
        $km = (int) preg_replace('/[^\d]/', '', (string) ($post['mileage'] ?? ''));
        $color = gtv_txt($post, 'color', 40);

        $ficha = ['tipo' => $tipo, 'sin_matricula' => $sinMatricula ? 1 : 0];
        foreach (gtv_campos_ficha() as $campo => [$label, $control, $grupo]) {
            // Los grupos que no aplican al tipo se vacían (p. ej. ITV en una bici).
            $ficha[$campo] = gtv_grupo_visible($grupo, $tipo) ? gtv_valor_campo($control, $post[$campo] ?? '') : null;
        }

        $ahora = gtv_now();
        try {
            $pdo->beginTransaction();
            if ($antes === null) {
                $pdo->prepare('INSERT INTO mod_gt_vehicles (client_id, plate, vin, brand, model, model_year, color, mileage) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
                    ->execute([$clientId, $sinMatricula ? 'SM-TMP-' . bin2hex(random_bytes(5)) : $matricula, $vin ?: null, $marca ?: null, $modelo ?: null, $anio > 0 ? $anio : null, $color ?: null, $km > 0 ? $km : null]);
                $id = (int) $pdo->lastInsertId();
                if ($sinMatricula) {
                    $pdo->prepare('UPDATE mod_gt_vehicles SET plate = ? WHERE id = ?')->execute(['SM-' . str_pad((string) $id, 6, '0', STR_PAD_LEFT), $id]);
                }
            } else {
                $plate = $sinMatricula
                    ? ((int) ($antes['sin_matricula'] ?? 0) === 1 ? (string) $antes['plate'] : 'SM-' . str_pad((string) $id, 6, '0', STR_PAD_LEFT))
                    : $matricula;
                $pdo->prepare('UPDATE mod_gt_vehicles SET plate = ?, vin = ?, brand = ?, model = ?, model_year = ?, color = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?')
                    ->execute([$plate, $vin ?: null, $marca ?: null, $modelo ?: null, $anio > 0 ? $anio : null, $color ?: ($antes['color'] ?? null), $id]);
            }
            $cols = array_keys($ficha);
            $existe = $pdo->prepare('SELECT COUNT(*) FROM mod_gt_veh_ficha WHERE vehicle_id = ?');
            $existe->execute([$id]);
            if ((int) $existe->fetchColumn() > 0) {
                $pdo->prepare('UPDATE mod_gt_veh_ficha SET ' . implode(', ', array_map(static fn ($c) => $c . ' = ?', $cols)) . ', updated_at = ?, updated_by = ? WHERE vehicle_id = ?')
                    ->execute(array_merge(array_values($ficha), [$ahora, $uid, $id]));
            } else {
                $pdo->prepare('INSERT INTO mod_gt_veh_ficha (vehicle_id, ' . implode(', ', $cols) . ', created_at, updated_at, updated_by) VALUES (?, ' . implode(', ', array_fill(0, count($cols), '?')) . ', ?, ?, ?)')
                    ->execute(array_merge([$id], array_values($ficha), [$ahora, $ahora, $uid]));
            }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('[gestion_taller] gtv_guardar: ' . $e->getMessage());
            return ['ok' => false, 'error' => 'No se pudo guardar el vehículo.'];
        }

        $aviso = '';
        if ($km > 0 && ($antes === null || $km !== (int) ($antes['mileage'] ?? 0))) {
            $aviso = gtv_km_registrar($pdo, $id, null, $km, $antes === null ? 'alta' : 'manual', $uid);
        }
        $despues = gtv_vehiculo($pdo, $id) ?? [];
        if ($antes === null) {
            gtv_propietarios($pdo, $despues);
            gtv_actividad_add($pdo, $id, 'alta', 'Alta del vehículo', [], $uid);
        } else {
            $cambios = gtv_diferencias($antes, $despues);
            if ($cambios !== []) {
                gtv_actividad_add($pdo, $id, 'edicion', count($cambios) . ' dato(s) modificado(s)', $cambios, $uid);
            }
        }
        gtv_ir_a_ficha($id);
        return ['ok' => true, 'message' => ($antes === null ? 'Vehículo dado de alta.' : 'Ficha actualizada.') . ($aviso !== '' ? ' ' . $aviso : ''), 'vehicle_id' => $id];
    }
}

if (!function_exists('gtv_diferencias')) {
    /** Cambios campo a campo (dato anterior y dato nuevo) para el registro de actividad. */
    function gtv_diferencias(array $antes, array $despues): array
    {
        $etiquetas = ['plate' => 'Matrícula', 'vin' => 'Bastidor / nº de serie', 'brand' => 'Marca', 'model' => 'Modelo', 'model_year' => 'Año', 'color' => 'Color', 'tipo' => 'Tipo'];
        foreach (gtv_campos_ficha() as $campo => [$label]) {
            $etiquetas[$campo] = $label;
        }
        $mostrar = static function (string $campo, $v): string {
            $v = trim((string) $v);
            if ($v === '') {
                return '—';
            }
            if ($campo === 'tipo') {
                return gtv_tipo($v)['label'];
            }
            $def = gtv_campos_ficha()[$campo][1] ?? '';
            if ($def === 'bool') {
                return (int) $v === 1 ? 'Sí' : '—';
            }
            if (str_starts_with($def, 'select:')) {
                return gtv_opciones(substr($def, 7))[$v] ?? $v;
            }
            return $v;
        };
        $out = [];
        foreach ($etiquetas as $campo => $label) {
            $a = $mostrar($campo, $antes[$campo] ?? '');
            $b = $mostrar($campo, $despues[$campo] ?? '');
            if (is_numeric($a) && is_numeric($b) && (float) $a === (float) $b) {
                continue;
            }
            if ($a !== $b) {
                $out[] = ['campo' => $label, 'antes' => $a, 'despues' => $b];
            }
        }
        return $out;
    }
}

if (!function_exists('gtv_subir_documento')) {
    function gtv_subir_documento(PDO $pdo, int $id, ?array $f, array $post, ?int $uid): array
    {
        if (!is_array($f) || (int) ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            return ['ok' => false, 'error' => 'No se recibió ningún fichero válido.'];
        }
        $tam = (int) ($f['size'] ?? 0);
        if ($tam <= 0 || $tam > 15 * 1024 * 1024) {
            return ['ok' => false, 'error' => 'El fichero está vacío o supera 15 MB.'];
        }
        $nombre = (string) ($f['name'] ?? 'documento');
        $ext = strtolower(pathinfo($nombre, PATHINFO_EXTENSION));
        if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif', 'heic', 'pdf', 'doc', 'docx', 'xls', 'xlsx', 'txt'], true)) {
            return ['ok' => false, 'error' => 'Formato no permitido (' . $ext . ').'];
        }
        if (!function_exists('app_module_upload_dir')) {
            return ['ok' => false, 'error' => 'El almacenamiento de subidas del core no está disponible en esta instalación.'];
        }
        $tipo = (string) ($post['tipo'] ?? 'otro');
        if (!isset(gtv_opciones('documento')[$tipo])) {
            $tipo = 'otro';
        }
        $dir = (string) app_module_upload_dir('gestion_taller', 'vehiculos');
        if ($dir === '') {
            return ['ok' => false, 'error' => 'No se pudo resolver el directorio de subidas.'];
        }
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $seguro = 'veh' . $id . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
        $tmp = (string) ($f['tmp_name'] ?? '');
        if (!(is_uploaded_file($tmp) ? move_uploaded_file($tmp, rtrim($dir, '/') . '/' . $seguro) : @rename($tmp, rtrim($dir, '/') . '/' . $seguro))) {
            return ['ok' => false, 'error' => 'No se pudo guardar el fichero subido.'];
        }
        $pdo->prepare('INSERT INTO mod_gt_veh_documentos (vehicle_id, tipo, nombre, ruta, mime, tamano, caduca, user_id, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$id, $tipo, mb_substr($nombre, 0, 190), 'uploads/media/gestion_taller/vehiculos/' . $seguro, (string) ($f['type'] ?? ''), $tam, gtv_valor_campo('date', $post['caduca'] ?? ''), $uid, gtv_now()]);
        gtv_actividad_add($pdo, $id, 'documento', 'Documento añadido: ' . gtv_opciones('documento')[$tipo] . ' · ' . $nombre, [], $uid);
        return ['ok' => true, 'message' => 'Documento subido.'];
    }
}

if (!function_exists('gtv_borrar_fichero')) {
    function gtv_borrar_fichero(string $ruta): void
    {
        if (!function_exists('app_module_upload_dir')) {
            return;
        }
        $f = rtrim((string) app_module_upload_dir('gestion_taller', 'vehiculos'), '/') . '/' . basename($ruta);
        if (is_file($f)) {
            @unlink($f);
        }
    }
}

if (!function_exists('gtv_lineas_de_orden')) {
    /** Mano de obra y piezas (no canceladas) de una orden del vehículo, como plantilla. */
    function gtv_lineas_de_orden(PDO $pdo, int $orderId, int $vehicleId): array
    {
        $chk = $pdo->prepare('SELECT COUNT(*) FROM mod_gt_work_orders WHERE id = ? AND vehicle_id = ?');
        $chk->execute([$orderId, $vehicleId]);
        if ((int) $chk->fetchColumn() === 0) {
            return [[], []];
        }
        $l = $pdo->prepare('SELECT concept, minutes, hourly_rate FROM mod_gt_labor_entries WHERE work_order_id = ? AND is_public = 1 ORDER BY id');
        $l->execute([$orderId]);
        $mo = array_map(static fn ($r) => ['concepto' => (string) $r['concept'], 'minutos' => (int) $r['minutes'], 'tarifa' => (float) $r['hourly_rate']], $l->fetchAll(PDO::FETCH_ASSOC) ?: []);
        $p = $pdo->prepare("SELECT part_name, quantity, unit_price, supplier_reference FROM mod_gt_parts_used WHERE work_order_id = ? AND is_public = 1 AND COALESCE(supply_status, '') <> 'cancelled' ORDER BY id");
        $p->execute([$orderId]);
        $pz = array_map(static fn ($r) => ['nombre' => (string) $r['part_name'], 'cantidad' => (float) $r['quantity'], 'precio' => (float) $r['unit_price'], 'referencia' => (string) ($r['supplier_reference'] ?? '')], $p->fetchAll(PDO::FETCH_ASSOC) ?: []);
        return [$mo, $pz];
    }
}

if (!function_exists('gtv_trabajo_guardar')) {
    function gtv_trabajo_guardar(PDO $pdo, string $op, array $post, ?int $uid): array
    {
        $id = (int) ($post['trabajo_id'] ?? 0);
        if ($op === 'trab_eliminar') {
            $pdo->prepare('UPDATE mod_gt_trabajos_tipo SET activo = 0, updated_at = ? WHERE id = ?')->execute([gtv_now(), $id]);
            return ['ok' => true, 'message' => 'Trabajo habitual retirado.'];
        }
        $nombre = gtv_txt($post, 'nombre', 160);
        if ($nombre === '') {
            return ['ok' => false, 'error' => 'Pon un nombre al trabajo habitual.'];
        }
        $mo = gtv_trabajo_lineas_texto((string) ($post['mano_obra'] ?? ''), [['concepto', 'txt'], ['minutos', 'num'], ['tarifa', 'num']]);
        $pz = gtv_trabajo_lineas_texto((string) ($post['piezas'] ?? ''), [['nombre', 'txt'], ['cantidad', 'num'], ['precio', 'num'], ['referencia', 'txt']]);
        foreach ($pz as &$p) {
            $p['cantidad'] = $p['cantidad'] > 0 ? $p['cantidad'] : 1;
        }
        unset($p);
        if ($mo === [] && $pz === []) {
            return ['ok' => false, 'error' => 'Añade al menos una operación o una pieza.'];
        }
        $tipo = (string) ($post['tipo_vehiculo'] ?? '');
        $tipo = isset(gtv_tipos()[$tipo]) ? $tipo : null;
        $vals = [$nombre, gtv_txt($post, 'descripcion', 2000) ?: null, $tipo, json_encode($mo, JSON_UNESCAPED_UNICODE), json_encode($pz, JSON_UNESCAPED_UNICODE), gtv_now()];
        if ($id > 0) {
            $pdo->prepare('UPDATE mod_gt_trabajos_tipo SET nombre = ?, descripcion = ?, tipo_vehiculo = ?, mano_obra_json = ?, piezas_json = ?, updated_at = ? WHERE id = ?')->execute(array_merge($vals, [$id]));
        } else {
            $pdo->prepare('INSERT INTO mod_gt_trabajos_tipo (nombre, descripcion, tipo_vehiculo, mano_obra_json, piezas_json, updated_at, usos, activo, user_id, created_at) VALUES (?, ?, ?, ?, ?, ?, 0, 1, ?, ?)')->execute(array_merge($vals, [$uid, gtv_now()]));
        }
        return ['ok' => true, 'message' => 'Trabajo habitual guardado.'];
    }
}

