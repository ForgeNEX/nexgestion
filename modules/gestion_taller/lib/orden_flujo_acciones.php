<?php
/**
 * Operaciones de escritura de la sección «Orden de trabajo y flujo operativo».
 * Cada fichero `actions/gtot_*.php` pasa el guard del módulo y llama a
 * `gtot_accion('<op>', ...)`. Todas devuelven {ok, message|error} y nunca
 * imprimen nada (el router re-pinta la vista con el resultado).
 */

require_once __DIR__ . '/orden_flujo.php';
require_once __DIR__ . '/almacen.php';

if (!function_exists('gtot_txt')) {
    function gtot_txt(array $d, string $k, int $max = 2000): string
    {
        return mb_substr(trim((string) ($d[$k] ?? '')), 0, $max);
    }
}

if (!function_exists('gtot_null')) {
    function gtot_null(string $v): ?string
    {
        return $v === '' ? null : $v;
    }
}

if (!function_exists('gtot_num')) {
    function gtot_num($v): ?float
    {
        $v = str_replace([' ', '€'], '', trim((string) $v));
        if ($v === '') {
            return null;
        }
        if (str_contains($v, ',')) {
            $v = str_replace(['.', ','], ['', '.'], $v);
        }
        return is_numeric($v) ? (float) $v : null;
    }
}

if (!function_exists('gtot_subir_fichero')) {
    /**
     * Guarda un fichero en el almacén de subidas del core
     * (uploads/media/gestion_taller/ot_documentos) y lo registra en la orden.
     * @return array{ok:bool,error?:string,id?:int}
     */
    function gtot_subir_fichero(PDO $pdo, int $orderId, ?array $fichero, string $area, ?int $userId): array
    {
        if (!is_array($fichero) || (int) ($fichero['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            return ['ok' => false, 'error' => 'No se recibió ningún fichero válido.'];
        }
        $tam = (int) ($fichero['size'] ?? 0);
        if ($tam <= 0 || $tam > 15 * 1024 * 1024) {
            return ['ok' => false, 'error' => 'El fichero está vacío o supera 15 MB.'];
        }
        $nombre = (string) ($fichero['name'] ?? 'documento');
        $ext = strtolower(pathinfo($nombre, PATHINFO_EXTENSION));
        $permitidas = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'heic', 'pdf', 'doc', 'docx', 'xls', 'xlsx', 'csv', 'txt', 'mp3', 'm4a', 'ogg', 'mp4', 'mov'];
        if (!in_array($ext, $permitidas, true)) {
            return ['ok' => false, 'error' => 'Formato no permitido (' . $ext . ').'];
        }
        if (!function_exists('app_module_upload_dir')) {
            return ['ok' => false, 'error' => 'El almacenamiento de subidas del core no está disponible en esta instalación.'];
        }
        $areas = gtot_documento_areas();
        if (!isset($areas[$area])) {
            $area = 'general';
        }
        try {
            $dir = app_module_upload_dir('gestion_taller', 'ot_documentos');
            if (!is_string($dir) || $dir === '') {
                return ['ok' => false, 'error' => 'No se pudo resolver el directorio de subidas.'];
            }
            if (!is_dir($dir)) {
                @mkdir($dir, 0775, true);
            }
            $seguro = 'ot' . $orderId . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
            $destino = rtrim($dir, '/') . '/' . $seguro;
            $tmp = (string) ($fichero['tmp_name'] ?? '');
            if (!(is_uploaded_file($tmp) ? move_uploaded_file($tmp, $destino) : @rename($tmp, $destino))) {
                return ['ok' => false, 'error' => 'No se pudo guardar el fichero subido.'];
            }
            $pdo->prepare('INSERT INTO mod_gt_ot_documentos (work_order_id, area, nombre, ruta, mime, tamano, user_id, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([$orderId, $area, mb_substr($nombre, 0, 190), 'uploads/media/gestion_taller/ot_documentos/' . $seguro, (string) ($fichero['type'] ?? ''), $tam, $userId ?: null, gtot_now()]);
            return ['ok' => true, 'id' => (int) $pdo->lastInsertId()];
        } catch (Throwable $e) {
            error_log('[gestion_taller] gtot_subir_fichero: ' . $e->getMessage());
            return ['ok' => false, 'error' => 'No se pudo subir el documento.'];
        }
    }
}

if (!function_exists('gtot_cierre_a_vehiculo')) {
    /**
     * Lleva al vehículo lo que se decide al cerrar: la próxima revisión (fecha y km)
     * a su ficha técnica y cada línea de «Recomendaciones» a sus recomendaciones
     * pendientes (sin duplicar). Devuelve un texto para el mensaje, o ''.
     */
    function gtot_cierre_a_vehiculo(PDO $pdo, int $orderId, ?int $uid): string
    {
        $hook = __DIR__ . '/vehiculos.php';
        if (!is_file($hook)) {
            return '';
        }
        require_once $hook;
        try {
            gtv_ensure_schema($pdo);
            $st = $pdo->prepare('SELECT o.vehicle_id, f.cierre_proxima_fecha, f.cierre_proxima_km, f.cierre_recomendaciones FROM mod_gt_work_orders o LEFT JOIN mod_gt_ot_ordenes f ON f.work_order_id = o.id WHERE o.id = ?');
            $st->execute([$orderId]);
            $c = $st->fetch(PDO::FETCH_ASSOC) ?: [];
            $vid = (int) ($c['vehicle_id'] ?? 0);
            if ($vid <= 0) {
                return '';
            }
            $fecha = trim((string) ($c['cierre_proxima_fecha'] ?? ''));
            $km = (int) ($c['cierre_proxima_km'] ?? 0);
            if ($fecha !== '' || $km > 0) {
                $ex = $pdo->prepare('SELECT COUNT(*) FROM mod_gt_veh_ficha WHERE vehicle_id = ?');
                $ex->execute([$vid]);
                if ((int) $ex->fetchColumn() === 0) {
                    $pdo->prepare("INSERT INTO mod_gt_veh_ficha (vehicle_id, tipo, sin_matricula, created_at, updated_at) VALUES (?, 'turismo', 0, ?, ?)")->execute([$vid, date('Y-m-d H:i:s'), date('Y-m-d H:i:s')]);
                }
                $pdo->prepare('UPDATE mod_gt_veh_ficha SET proximo_mant_fecha = COALESCE(?, proximo_mant_fecha), proximo_mant_km = COALESCE(?, proximo_mant_km), updated_at = ? WHERE vehicle_id = ?')
                    ->execute([$fecha !== '' ? substr($fecha, 0, 10) : null, $km > 0 ? $km : null, date('Y-m-d H:i:s'), $vid]);
            }
            $nuevas = 0;
            foreach (preg_split('/\R+/', (string) ($c['cierre_recomendaciones'] ?? '')) ?: [] as $linea) {
                $linea = trim((string) preg_replace('/^[\s\-•*·]+/u', '', (string) $linea));
                if ($linea === '') {
                    continue;
                }
                $dup = $pdo->prepare("SELECT COUNT(*) FROM mod_gt_veh_recomendaciones WHERE vehicle_id = ? AND work_order_id = ? AND descripcion = ?");
                $dup->execute([$vid, $orderId, mb_substr($linea, 0, 255)]);
                if ((int) $dup->fetchColumn() > 0) {
                    continue;
                }
                $pdo->prepare("INSERT INTO mod_gt_veh_recomendaciones (vehicle_id, work_order_id, descripcion, urgencia, plazo_fecha, plazo_km, estado, user_id, created_at, updated_at) VALUES (?, ?, ?, 'media', ?, ?, 'pendiente', ?, ?, ?)")
                    ->execute([$vid, $orderId, mb_substr($linea, 0, 255), $fecha !== '' ? substr($fecha, 0, 10) : null, $km > 0 ? $km : null, $uid ?: null, date('Y-m-d H:i:s'), date('Y-m-d H:i:s')]);
                $nuevas++;
            }
            return $nuevas > 0 ? ' ' . $nuevas . ' recomendación(es) añadida(s) a la ficha del vehículo.' : '';
        } catch (Throwable $e) {
            error_log('[gestion_taller] gtot_cierre_a_vehiculo: ' . $e->getMessage());
            return '';
        }
    }
}

if (!function_exists('gtot_accion')) {
    /**
     * @param array<string,mixed> $post
     * @param array<string,mixed> $files
     * @return array{ok:bool,error?:string,message?:string}
     */
    function gtot_accion(string $op, PDO $pdo, array $post, array $files, ?int $uid): array
    {
        gtot_ensure_schema($pdo);
        $uid = $uid ?: null;
        $ahora = gtot_now();

        /* --- Operaciones de configuración (sin orden) --- */
        switch ($op) {
            case 'fase_guardar':
                return gtot_fase_guardar($pdo, gtot_txt($post, 'slug_original', 60), $post, $uid);
            case 'fase_mover':
                return gtot_fase_mover($pdo, gtot_txt($post, 'slug', 60), gtot_txt($post, 'direccion', 10));
            case 'fase_borrar':
                return gtot_fase_borrar($pdo, gtot_txt($post, 'slug', 60), gtot_txt($post, 'destino', 60), $uid);
            case 'fases_restablecer':
                return gtot_fases_restablecer($pdo);
            case 'ajustes_guardar':
                $iva = gtot_num($post['iva_pct'] ?? '');
                $tarifa = gtot_num($post['tarifa_hora'] ?? '');
                $check = gtot_checklist_desde_texto((string) ($post['checklist'] ?? ''));
                if ($check === []) {
                    return ['ok' => false, 'error' => 'El checklist final necesita al menos un punto.'];
                }
                try {
                    gtot_ajuste_guardar($pdo, 'reglas_globales', !empty($post['reglas_globales']) ? '1' : '0');
                    gtot_ajuste_guardar($pdo, 'iva_pct', (string) max(0, $iva ?? 21));
                    gtot_ajuste_guardar($pdo, 'tarifa_hora', (string) max(0, $tarifa ?? 45));
                    gtot_ajuste_guardar($pdo, 'checklist', (string) json_encode($check, JSON_UNESCAPED_UNICODE));
                } catch (Throwable $e) {
                    error_log('[gestion_taller] ajustes_guardar: ' . $e->getMessage());
                    return ['ok' => false, 'error' => 'No se pudieron guardar los ajustes.'];
                }
                return ['ok' => true, 'message' => 'Ajustes guardados. El checklist nuevo se aplica a las órdenes que aún no lo tenían.'];
        }

        /* --- Operaciones sobre una orden --- */
        $orderId = (int) ($post['work_order_id'] ?? 0);
        $datos = $orderId > 0 ? gtot_cargar($pdo, $orderId) : null;
        if ($datos === null) {
            return ['ok' => false, 'error' => 'No se encontró la orden.'];
        }
        $orden = $datos['orden'];
        $flujo = $datos['flujo'];
        $cerrada = (string) $orden['status'] === 'entregado';
        $permitidasCerrada = ['comunicacion_guardar', 'comunicacion_eliminar', 'documento_subir', 'documento_eliminar', 'cierre_guardar'];
        if ($cerrada && !in_array($op, $permitidasCerrada, true)) {
            return ['ok' => false, 'error' => 'La orden está entregada y cerrada: solo se admiten comunicaciones, documentos y datos de cierre.'];
        }

        try {
            switch ($op) {
                case 'cambiar_fase':
                    return gtot_cambiar_fase($pdo, $orderId, gtot_txt($post, 'fase', 60), gtot_txt($post, 'nota'), $uid);

                case 'pausar':
                    return gtot_pausar($pdo, $orderId, gtot_txt($post, 'causa', 20), gtot_txt($post, 'nota'), $uid);

                case 'reanudar':
                    return gtot_reanudar($pdo, $orderId, gtot_txt($post, 'nota'), $uid);

                case 'cabecera_guardar':
                    $prioridades = gt_priority_options();
                    $prioridad = gtot_txt($post, 'priority', 20);
                    if (!isset($prioridades[$prioridad])) {
                        $prioridad = (string) ($orden['priority'] ?? 'media');
                    }
                    $responsable = (int) ($post['assigned_user_id'] ?? 0);
                    $km = gtot_num($post['km_entrada'] ?? '');
                    $entrega = gtot_fecha_input((string) ($post['promised_delivery_at'] ?? ''));
                    $pdo->beginTransaction();
                    $pdo->prepare('UPDATE mod_gt_work_orders SET assigned_user_id = ?, priority = ?, promised_delivery_at = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?')
                        ->execute([$responsable > 0 ? $responsable : null, $prioridad, $entrega, $orderId]);
                    if (array_key_exists('general_notes', $post)) {
                        $pdo->prepare('UPDATE mod_gt_work_orders SET general_notes = ? WHERE id = ?')->execute([gtot_null(gtot_txt($post, 'general_notes', 4000)), $orderId]);
                    }
                    $pdo->prepare('UPDATE mod_gt_ot_ordenes SET ubicacion = ?, km_entrada = ?, updated_at = ? WHERE work_order_id = ?')
                        ->execute([gtot_null(gtot_txt($post, 'ubicacion', 80)), $km !== null ? (int) $km : null, $ahora, $orderId]);
                    if ($km !== null && (int) $km > (int) ($orden['mileage'] ?? 0)) {
                        $pdo->prepare('UPDATE mod_gt_vehicles SET mileage = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?')->execute([(int) $km, (int) $orden['vehicle_id']]);
                    }
                    $gtvHook = __DIR__ . '/vehiculos.php';
                    if ($km !== null && (int) $km > 0 && is_file($gtvHook)) {
                        require_once $gtvHook;
                        if (function_exists('gtv_km_registrar')) {
                            $gtvAvisoKm = gtv_km_registrar($pdo, (int) $orden['vehicle_id'], $orderId, (int) $km, 'orden', $uid);
                        }
                    }
                    gtot_evento_taller($pdo, $orderId, 'planning', 'Cabecera de la orden actualizada', 'Responsable, prioridad, ubicación y km revisados en el flujo operativo.', false, $uid);
                    $pdo->commit();
                    return ['ok' => true, 'message' => 'Cabecera guardada.' . (!empty($gtvAvisoKm) ? ' ' . $gtvAvisoKm : '')];

                case 'solicitud_guardar':
                    $motivo = gtot_txt($post, 'breakdown_reason', 4000);
                    if ($motivo === '') {
                        return ['ok' => false, 'error' => 'El motivo del cliente no puede quedar vacío.'];
                    }
                    $pdo->prepare('UPDATE mod_gt_work_orders SET breakdown_reason = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?')->execute([$motivo, $orderId]);
                    $pdo->prepare('UPDATE mod_gt_ot_ordenes SET sintomas = ?, trabajos_solicitados = ?, updated_at = ? WHERE work_order_id = ?')
                        ->execute([gtot_null(gtot_txt($post, 'sintomas', 4000)), gtot_null(gtot_txt($post, 'trabajos_solicitados', 4000)), $ahora, $orderId]);
                    return ['ok' => true, 'message' => 'Solicitud del cliente guardada.'];

                case 'tarea_guardar':
                    $id = (int) ($post['tarea_id'] ?? 0);
                    $operacion = gtot_txt($post, 'operacion', 180);
                    if ($operacion === '') {
                        return ['ok' => false, 'error' => 'Describe la operación de la tarea.'];
                    }
                    $estados = gtot_tarea_estados();
                    $estado = gtot_txt($post, 'estado', 20);
                    if (!isset($estados[$estado])) {
                        $estado = 'pendiente';
                    }
                    $prev = gtot_num($post['minutos_previstos'] ?? '');
                    $real = gtot_num($post['minutos_reales'] ?? '');
                    $resp = (int) ($post['responsable_user_id'] ?? 0);
                    $obs = gtot_null(gtot_txt($post, 'observaciones'));
                    $pdo->beginTransaction();
                    if ($id > 0) {
                        $t = $pdo->prepare('SELECT * FROM mod_gt_ot_tareas WHERE id = ? AND work_order_id = ?');
                        $t->execute([$id, $orderId]);
                        $tarea = $t->fetch(PDO::FETCH_ASSOC);
                        if (!is_array($tarea)) {
                            $pdo->rollBack();
                            return ['ok' => false, 'error' => 'La tarea no pertenece a esta orden.'];
                        }
                        [$iniciada, $completada, $realCalc] = gtot_tarea_tiempos($pdo, $tarea, $estado, $ahora, $real !== null ? (int) $real : null);
                        $pdo->prepare('UPDATE mod_gt_ot_tareas SET operacion = ?, responsable_user_id = ?, estado = ?, minutos_previstos = ?, minutos_reales = ?, observaciones = ?, iniciada_at = ?, completed_at = ?, updated_at = ? WHERE id = ?')
                            ->execute([$operacion, $resp > 0 ? $resp : null, $estado, $prev !== null ? (int) $prev : null, $realCalc, $obs, $iniciada, $completada, $ahora, $id]);
                    } else {
                        $o = $pdo->prepare('SELECT COALESCE(MAX(orden), 0) FROM mod_gt_ot_tareas WHERE work_order_id = ?');
                        $o->execute([$orderId]);
                        $pdo->prepare('INSERT INTO mod_gt_ot_tareas (work_order_id, operacion, responsable_user_id, estado, minutos_previstos, minutos_reales, observaciones, orden, created_by_user_id, iniciada_at, completed_at, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                            ->execute([$orderId, $operacion, $resp > 0 ? $resp : null, $estado, $prev !== null ? (int) $prev : null, $real !== null ? (int) $real : null, $obs, (int) $o->fetchColumn() + 1, $uid, $estado === 'en_curso' ? $ahora : null, $estado === 'hecha' ? $ahora : null, $ahora, $ahora]);
                        $id = (int) $pdo->lastInsertId();
                    }
                    $imputado = gtot_imputar_mano_obra($pdo, $orderId, $id, !empty($post['imputar']));
                    $pdo->commit();
                    return ['ok' => true, 'message' => 'Tarea guardada.' . ($imputado ? ' Tiempo real imputado a mano de obra.' : '')];

                case 'tarea_estado':
                    $id = (int) ($post['tarea_id'] ?? 0);
                    $estado = gtot_txt($post, 'estado', 20);
                    if (!isset(gtot_tarea_estados()[$estado])) {
                        return ['ok' => false, 'error' => 'Estado de tarea no válido.'];
                    }
                    $t = $pdo->prepare('SELECT * FROM mod_gt_ot_tareas WHERE id = ? AND work_order_id = ?');
                    $t->execute([$id, $orderId]);
                    $tarea = $t->fetch(PDO::FETCH_ASSOC);
                    if (!is_array($tarea)) {
                        return ['ok' => false, 'error' => 'La tarea no pertenece a esta orden.'];
                    }
                    [$iniciada, $completada, $real] = gtot_tarea_tiempos($pdo, $tarea, $estado, $ahora, null);
                    $pdo->prepare('UPDATE mod_gt_ot_tareas SET estado = ?, iniciada_at = ?, completed_at = ?, minutos_reales = ?, updated_at = ? WHERE id = ? AND work_order_id = ?')
                        ->execute([$estado, $iniciada, $completada, $real, $ahora, $id, $orderId]);
                    return ['ok' => true, 'message' => 'Tarea marcada como ' . mb_strtolower(gtot_tarea_estados()[$estado], 'UTF-8') . '.'];

                case 'tarea_eliminar':
                    $pdo->prepare('DELETE FROM mod_gt_ot_tareas WHERE id = ? AND work_order_id = ?')->execute([(int) ($post['tarea_id'] ?? 0), $orderId]);
                    return ['ok' => true, 'message' => 'Tarea eliminada. Si tenía tiempo imputado, la línea de mano de obra se conserva.'];

                case 'diagnosis_guardar':
                    $pdo->prepare('UPDATE mod_gt_ot_ordenes SET diag_codigos = ?, diag_parametros = ?, diag_pruebas = ?, diag_mediciones = ?, diag_hipotesis = ?, diag_causa = ?, updated_at = ? WHERE work_order_id = ?')
                        ->execute([
                            gtot_null(gtot_txt($post, 'diag_codigos', 4000)),
                            gtot_null(gtot_txt($post, 'diag_parametros', 4000)),
                            gtot_null(gtot_txt($post, 'diag_pruebas', 4000)),
                            gtot_null(gtot_txt($post, 'diag_mediciones', 4000)),
                            gtot_null(gtot_txt($post, 'diag_hipotesis', 4000)),
                            gtot_null(gtot_txt($post, 'diag_causa', 4000)),
                            $ahora,
                            $orderId,
                        ]);
                    if (gtot_txt($post, 'diag_causa') !== '' && trim((string) ($flujo['diag_causa'] ?? '')) === '') {
                        gtot_evento_taller($pdo, $orderId, 'note', 'Causa de la avería confirmada', gtot_txt($post, 'diag_causa', 500), false, $uid);
                    }
                    return ['ok' => true, 'message' => 'Diagnosis guardada.'];

                case 'presupuesto_linea_guardar':
                    $concepto = gtot_txt($post, 'concepto', 180);
                    $importe = gtot_num($post['importe'] ?? '');
                    $tipo = gtot_txt($post, 'tipo', 20) === 'descuento' ? 'descuento' : 'externo';
                    if ($concepto === '' || $importe === null) {
                        return ['ok' => false, 'error' => 'Indica concepto e importe.'];
                    }
                    $pdo->prepare('INSERT INTO mod_gt_ot_presupuesto_lineas (work_order_id, tipo, concepto, proveedor, importe, created_at) VALUES (?, ?, ?, ?, ?, ?)')
                        ->execute([$orderId, $tipo, $concepto, gtot_null(gtot_txt($post, 'proveedor', 180)), abs($importe), $ahora]);
                    return ['ok' => true, 'message' => ($tipo === 'descuento' ? 'Descuento añadido.' : 'Servicio externo añadido.') . gtot_presupuesto_sincronizar($pdo, $orderId)];

                case 'presupuesto_linea_eliminar':
                    $pdo->prepare('DELETE FROM mod_gt_ot_presupuesto_lineas WHERE id = ? AND work_order_id = ?')->execute([(int) ($post['linea_id'] ?? 0), $orderId]);
                    return ['ok' => true, 'message' => 'Línea eliminada del presupuesto.' . gtot_presupuesto_sincronizar($pdo, $orderId)];

                case 'presupuesto_iva':
                    $iva = gtot_num($post['iva_pct'] ?? '');
                    if ($iva === null || $iva < 0 || $iva > 100) {
                        return ['ok' => false, 'error' => 'IVA no válido.'];
                    }
                    $pdo->prepare('UPDATE mod_gt_ot_ordenes SET iva_pct = ?, updated_at = ? WHERE work_order_id = ?')->execute([$iva, $ahora, $orderId]);
                    return ['ok' => true, 'message' => 'Impuesto actualizado.' . gtot_presupuesto_sincronizar($pdo, $orderId, $iva)];

                case 'presupuesto_sincronizar':
                    $txt = gtot_presupuesto_sincronizar($pdo, $orderId);
                    return ['ok' => true, 'message' => $txt !== '' ? trim($txt) : 'No hay presupuesto del cliente que actualizar.'];

                case 'presupuesto_version':
                    $piezas = gtot_piezas($pdo, $orderId);
                    $mo = gtot_mano_obra($pdo, $orderId);
                    $lineas = gtot_presupuesto_lineas($pdo, $orderId);
                    $tot = gtot_presupuesto_totales($pdo, $orderId);
                    $v = $pdo->prepare('SELECT COALESCE(MAX(version), 0) FROM mod_gt_ot_presupuesto_versiones WHERE work_order_id = ?');
                    $v->execute([$orderId]);
                    $n = (int) $v->fetchColumn() + 1;
                    $snap = [
                        'totales' => $tot,
                        'mano_obra' => array_map(static fn ($l) => ['concepto' => $l['concept'], 'minutos' => (int) $l['minutes'], 'tarifa' => (float) $l['hourly_rate']], $mo),
                        'piezas' => array_map(static fn ($p) => ['pieza' => $p['part_name'], 'cantidad' => (float) $p['quantity'], 'precio' => (float) $p['unit_price'], 'material' => $p['material_estado']], $piezas),
                        'lineas' => array_map(static fn ($l) => ['tipo' => $l['tipo'], 'concepto' => $l['concepto'], 'proveedor' => $l['proveedor'], 'importe' => (float) $l['importe']], $lineas),
                    ];
                    $pdo->prepare('INSERT INTO mod_gt_ot_presupuesto_versiones (work_order_id, version, total, snapshot_json, nota, user_id, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)')
                        ->execute([$orderId, $n, $tot['total'], json_encode($snap, JSON_UNESCAPED_UNICODE), gtot_null(gtot_txt($post, 'nota', 255)), $uid, $ahora]);
                    gtot_evento_taller($pdo, $orderId, 'note', 'Presupuesto v' . $n . ' guardado', 'Total ' . gtot_dinero($tot['total']), false, $uid);
                    return ['ok' => true, 'message' => 'Versión ' . $n . ' del presupuesto guardada (' . gtot_dinero($tot['total']) . ').'];

                case 'autorizacion_guardar':
                    $resultados = gtot_autorizacion_resultados();
                    $resultado = gtot_txt($post, 'resultado', 20);
                    $canal = gtot_txt($post, 'canal', 20);
                    if (!isset($resultados[$resultado])) {
                        return ['ok' => false, 'error' => 'Indica si el cliente aprueba, rechaza o aprueba parcialmente.'];
                    }
                    if (!isset(gtot_canales()[$canal])) {
                        return ['ok' => false, 'error' => 'Indica el canal por el que autoriza el cliente.'];
                    }
                    $alcance = gtot_txt($post, 'alcance', 4000);
                    if ($resultado === 'parcial' && $alcance === '') {
                        return ['ok' => false, 'error' => 'En una aprobación parcial detalla qué trabajos se aprueban.'];
                    }
                    $docId = null;
                    $f = $files['evidencia'] ?? null;
                    if (is_array($f) && (int) ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                        $sub = gtot_subir_fichero($pdo, $orderId, $f, 'autorizacion', $uid);
                        if (!$sub['ok']) {
                            return $sub;
                        }
                        $docId = (int) $sub['id'];
                    }
                    $fecha = gtot_fecha_input((string) ($post['fecha'] ?? '')) ?? $ahora;
                    $importe = gtot_num($post['importe'] ?? '');
                    $pdo->beginTransaction();
                    $pdo->prepare('INSERT INTO mod_gt_ot_autorizaciones (work_order_id, resultado, canal, importe, alcance, fecha, user_id, documento_id, notas, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                        ->execute([$orderId, $resultado, $canal, $importe, gtot_null($alcance), $fecha, $uid, $docId, gtot_null(gtot_txt($post, 'notas')), $ahora]);
                    // El presupuesto del taller (portal del cliente) refleja la decisión.
                    $est = gtot_estimacion_taller($pdo, $orderId);
                    if ($est !== null && in_array($resultado, ['aprobado', 'rechazado'], true)) {
                        $pdo->prepare('UPDATE mod_gt_estimates SET status = ?, approved_at = ?, approval_note = ?, updated_at = CURRENT_TIMESTAMP WHERE work_order_id = ?')
                            ->execute([$resultado === 'aprobado' ? 'approved' : 'rejected', $resultado === 'aprobado' ? $fecha : null, mb_substr('Registrada en taller (' . gtot_canales()[$canal] . ')', 0, 255), $orderId]);
                    }
                    gtot_evento_taller($pdo, $orderId, 'note', 'Autorización del cliente: ' . $resultados[$resultado], 'Canal: ' . gtot_canales()[$canal] . ($alcance !== '' ? '. Alcance: ' . $alcance : ''), true, $uid);
                    gtot_historial_add($pdo, $orderId, 'autorizacion', (string) $flujo['fase'], (string) $flujo['fase'], $resultados[$resultado] . ' por ' . gtot_canales()[$canal], $uid);
                    $pdo->commit();
                    return ['ok' => true, 'message' => 'Autorización registrada: ' . mb_strtolower($resultados[$resultado], 'UTF-8') . '.'];

                case 'preautorizar':
                    $si = !empty($post['preautorizado']);
                    $nota = gtot_txt($post, 'preautorizado_nota', 255);
                    if ($si && $nota === '') {
                        return ['ok' => false, 'error' => 'Indica qué trabajos están preautorizados y por quién.'];
                    }
                    $pdo->prepare('UPDATE mod_gt_ot_ordenes SET preautorizado = ?, preautorizado_nota = ?, updated_at = ? WHERE work_order_id = ?')
                        ->execute([$si ? 1 : 0, gtot_null($nota), $ahora, $orderId]);
                    gtot_historial_add($pdo, $orderId, 'autorizacion', (string) $flujo['fase'], (string) $flujo['fase'], $si ? 'Trabajos preautorizados: ' . $nota : 'Preautorización retirada', $uid);
                    return ['ok' => true, 'message' => $si ? 'Trabajos marcados como preautorizados.' : 'Preautorización retirada.'];

                case 'material_guardar':
                    $partId = (int) ($post['part_id'] ?? 0);
                    $estados = gtot_material_estados();
                    $estado = gtot_txt($post, 'estado', 20);
                    $estadoPieza = gtot_txt($post, 'estado_pieza', 20);
                    if ($estadoPieza !== '') {
                        // Estado único de la pieza (aprovisionamiento) → estado de material equivalente.
                        if (!isset(gt_part_supply_status_options()[$estadoPieza])) {
                            return ['ok' => false, 'error' => 'Estado de la pieza no válido.'];
                        }
                        $estado = gtot_material_estado_por_defecto($estadoPieza);
                    }
                    if (!isset($estados[$estado])) {
                        return ['ok' => false, 'error' => 'Estado de material no válido.'];
                    }
                    $p = $pdo->prepare('SELECT * FROM mod_gt_parts_used WHERE id = ? AND work_order_id = ?');
                    $p->execute([$partId, $orderId]);
                    $pieza = $p->fetch(PDO::FETCH_ASSOC);
                    if (!is_array($pieza)) {
                        return ['ok' => false, 'error' => 'La pieza no pertenece a esta orden.'];
                    }
                    if ($estadoPieza !== '' && $estadoPieza !== (string) ($pieza['supply_status'] ?? '') && is_file(__DIR__ . '/compras.php')) {
                        require_once __DIR__ . '/compras.php';
                        if (function_exists('gtcmp_seguimiento_permitidos')) {
                            $pedidoPieza = gtcmp_pedidos_de_piezas($pdo, [$partId])[$partId] ?? null;
                            $permitidos = gtcmp_seguimiento_permitidos((string) ($pieza['supply_status'] ?? 'stock'), $pedidoPieza);
                            if ($pedidoPieza === null) {
                                $permitidos[] = 'cancelled';
                            }
                            if (!in_array($estadoPieza, $permitidos, true)) {
                                return ['ok' => false, 'error' => $pedidoPieza !== null
                                    ? 'La pieza está en el pedido ' . $pedidoPieza['public_code'] . ': su estado lo lleva Compras.'
                                    : 'Ese estado no se pone a mano: «Pedida» y «Recibida» las marca Compras al enviar y recibir el pedido.'];
                            }
                        }
                    }
                    gtalm_prepare($pdo);
                    $pdo->beginTransaction();
                    $ex = $pdo->prepare('SELECT COUNT(*) FROM mod_gt_ot_materiales WHERE part_id = ?');
                    $ex->execute([$partId]);
                    $vals = [$estado, gtot_null(gtot_txt($post, 'numero_pedido', 60)), gtot_null(gtot_txt($post, 'nota', 255)), $uid, $ahora];
                    if ((int) $ex->fetchColumn() > 0) {
                        $pdo->prepare('UPDATE mod_gt_ot_materiales SET estado = ?, numero_pedido = ?, nota = ?, user_id = ?, updated_at = ? WHERE part_id = ?')->execute(array_merge($vals, [$partId]));
                    } else {
                        $pdo->prepare('INSERT INTO mod_gt_ot_materiales (estado, numero_pedido, nota, user_id, updated_at, part_id, work_order_id) VALUES (?, ?, ?, ?, ?, ?, ?)')->execute(array_merge($vals, [$partId, $orderId]));
                    }
                    // Aprovisionamiento del taller (pestaña Piezas y Pedidos) coherente con el
                    // material: los dos dicen siempre lo mismo sobre si la pieza está pendiente,
                    // montada o devuelta.
                    $supply = (string) ($pieza['supply_status'] ?? 'stock');
                    $nuevoSupply = match ($estado) {
                        'consumida' => 'installed',
                        'devuelta' => 'cancelled',
                        'pendiente' => in_array($supply, ['to_order', 'ordered'], true) ? $supply : 'to_order',
                        'reservada' => in_array($supply, ['to_order', 'ordered', 'cancelled', 'installed'], true) ? 'received' : $supply,
                        default => in_array($supply, ['cancelled', 'installed', 'to_order', 'ordered'], true) ? 'stock' : $supply,
                    };
                    if ($nuevoSupply !== $supply) {
                        $col = match ($nuevoSupply) {
                            'installed' => ', installed_at = ?',
                            'received' => ', received_at = ?',
                            default => '',
                        };
                        $pdo->prepare('UPDATE mod_gt_parts_used SET supply_status = ?' . $col . ' WHERE id = ?')
                            ->execute($col !== '' ? [$nuevoSupply, $ahora, $partId] : [$nuevoSupply, $partId]);
                    }
                    // Consumida = montada: descuenta del almacén ERP (devuelta, lo repone).
                    gtalm_sync_part($pdo, $partId, (int) $uid);
                    gtot_evento_taller($pdo, $orderId, 'parts', 'Pieza: ' . (string) $pieza['part_name'], gt_part_supply_status_label($nuevoSupply), false, $uid);
                    $pdo->commit();
                    if (($nuevoSupply === 'cancelled') !== ($supply === 'cancelled')) {
                        // Una pieza devuelta deja de cobrarse (y al revés): el presupuesto cambia.
                        $extra = gtot_presupuesto_sincronizar($pdo, $orderId);
                        return ['ok' => true, 'message' => 'Pieza «' . (string) $pieza['part_name'] . '» → ' . mb_strtolower(gt_part_supply_status_label($nuevoSupply), 'UTF-8') . '.' . $extra];
                    }
                    return ['ok' => true, 'message' => 'Pieza «' . (string) $pieza['part_name'] . '» → ' . mb_strtolower(gt_part_supply_status_label($nuevoSupply), 'UTF-8') . '.'];

                case 'comunicacion_guardar':
                    $canal = gtot_txt($post, 'canal', 20);
                    $resumen = gtot_txt($post, 'resumen', 4000);
                    if (!isset(gtot_canales()[$canal]) || $resumen === '') {
                        return ['ok' => false, 'error' => 'Indica canal y resumen de la comunicación.'];
                    }
                    $dir = gtot_txt($post, 'direccion', 20);
                    if (!isset(gtot_direcciones()[$dir])) {
                        $dir = 'saliente';
                    }
                    $fecha = gtot_fecha_input((string) ($post['fecha'] ?? '')) ?? $ahora;
                    $acuerdo = !empty($post['es_acuerdo']);
                    $pdo->prepare('INSERT INTO mod_gt_ot_comunicaciones (work_order_id, canal, direccion, asunto, resumen, es_acuerdo, contacto, fecha, user_id, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                        ->execute([$orderId, $canal, $dir, gtot_null(gtot_txt($post, 'asunto', 180)), $resumen, $acuerdo ? 1 : 0, gtot_null(gtot_txt($post, 'contacto', 160)), $fecha, $uid, $ahora]);
                    gtot_evento_taller($pdo, $orderId, 'note', ($acuerdo ? 'Acuerdo con el cliente' : 'Comunicación') . ' · ' . gtot_canales()[$canal], $resumen, false, $uid);
                    return ['ok' => true, 'message' => $acuerdo ? 'Acuerdo registrado.' : 'Comunicación registrada.'];

                case 'comunicacion_eliminar':
                    $pdo->prepare('DELETE FROM mod_gt_ot_comunicaciones WHERE id = ? AND work_order_id = ?')->execute([(int) ($post['comunicacion_id'] ?? 0), $orderId]);
                    return ['ok' => true, 'message' => 'Comunicación eliminada.'];

                case 'checklist_guardar':
                    $estados = gtot_checklist_estados();
                    $items = is_array($post['items'] ?? null) ? $post['items'] : [];
                    $pdo->beginTransaction();
                    $up = $pdo->prepare('UPDATE mod_gt_ot_checklist SET estado = ?, nota = ?, user_id = ?, updated_at = ? WHERE id = ? AND work_order_id = ?');
                    foreach ($items as $itemId => $item) {
                        $estado = (string) ($item['estado'] ?? 'pendiente');
                        if (!isset($estados[$estado])) {
                            $estado = 'pendiente';
                        }
                        $up->execute([$estado, gtot_null(mb_substr(trim((string) ($item['nota'] ?? '')), 0, 255)), $uid, $ahora, (int) $itemId, $orderId]);
                    }
                    $pdo->prepare('UPDATE mod_gt_ot_ordenes SET control_notas = ?, updated_at = ? WHERE work_order_id = ?')
                        ->execute([gtot_null(gtot_txt($post, 'control_notas', 4000)), $ahora, $orderId]);
                    $pdo->commit();
                    $bloq = gtot_bloqueos_terminar($pdo, $orderId);
                    return ['ok' => true, 'message' => 'Control final guardado.' . ($bloq === [] ? ' La orden puede darse por terminada.' : '')];

                case 'checklist_anadir':
                    $etiqueta = gtot_txt($post, 'etiqueta', 180);
                    if ($etiqueta === '') {
                        return ['ok' => false, 'error' => 'Escribe el punto de control.'];
                    }
                    $o = $pdo->prepare('SELECT COALESCE(MAX(orden), 0) FROM mod_gt_ot_checklist WHERE work_order_id = ?');
                    $o->execute([$orderId]);
                    $pdo->prepare('INSERT INTO mod_gt_ot_checklist (work_order_id, clave, etiqueta, estado, orden, user_id, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?)')
                        ->execute([$orderId, 'extra_' . bin2hex(random_bytes(3)) . '_x', $etiqueta, 'pendiente', (int) $o->fetchColumn() + 1, $uid, $ahora]);
                    return ['ok' => true, 'message' => 'Punto de control añadido.'];

                case 'checklist_eliminar':
                    $pdo->prepare('DELETE FROM mod_gt_ot_checklist WHERE id = ? AND work_order_id = ?')->execute([(int) ($post['item_id'] ?? 0), $orderId]);
                    return ['ok' => true, 'message' => 'Punto de control eliminado.'];

                case 'cierre_guardar':
                    $factura = gtot_txt($post, 'cierre_factura_num', 60);
                    $sinFactura = gtot_txt($post, 'cierre_sin_factura_motivo', 255);
                    $metodos = gt_payment_method_options();
                    $estadosPago = gt_payment_status_options();
                    $metodo = gtot_txt($post, 'payment_method', 80);
                    $estadoPago = gtot_txt($post, 'payment_status', 40);
                    $cobrado = gtot_num($post['paid_amount'] ?? '');
                    // La factura se registra en Facturación (fact_registrar / fact_sin_factura): aquí solo
                    // se toca si llega el campo (compatibilidad), para no tener dos fuentes distintas.
                    if (!array_key_exists('cierre_factura_num', $post) && !array_key_exists('cierre_sin_factura_motivo', $post)) {
                        $factura = trim((string) ($flujo['cierre_factura_num'] ?? ''));
                        $sinFactura = trim((string) ($flujo['cierre_sin_factura_motivo'] ?? ''));
                        $post['cierre_factura_fecha'] = substr((string) ($flujo['cierre_factura_fecha'] ?? ''), 0, 10);
                    }
                    $pdo->beginTransaction();
                    $pdo->prepare('UPDATE mod_gt_ot_ordenes SET cierre_factura_num = ?, cierre_factura_fecha = ?, cierre_sin_factura_motivo = ?, cierre_garantia = ?, cierre_recomendaciones = ?,
                                   cierre_proxima_fecha = ?, cierre_proxima_km = ?, cierre_entregado_a = ?, cierre_entregado_at = ?, updated_at = ? WHERE work_order_id = ?')
                        ->execute([
                            gtot_null($factura),
                            gtot_fecha_input((string) ($post['cierre_factura_fecha'] ?? ''), false),
                            $factura !== '' ? null : gtot_null($sinFactura),
                            gtot_null(gtot_txt($post, 'cierre_garantia')),
                            gtot_null(gtot_txt($post, 'cierre_recomendaciones')),
                            gtot_fecha_input((string) ($post['cierre_proxima_fecha'] ?? ''), false),
                            ($km = gtot_num($post['cierre_proxima_km'] ?? '')) !== null ? (int) $km : null,
                            gtot_null(gtot_txt($post, 'cierre_entregado_a', 160)),
                            gtot_fecha_input((string) ($post['cierre_entregado_at'] ?? '')),
                            $ahora,
                            $orderId,
                        ]);
                    foreach (['firma_cliente', 'firma_taller'] as $campoFirma) {
                        $firma = (string) ($post[$campoFirma] ?? '');
                        if (str_starts_with($firma, 'data:image/png;base64,') && strlen($firma) < 2_000_000) {
                            $pdo->prepare('UPDATE mod_gt_ot_ordenes SET ' . $campoFirma . ' = ? WHERE work_order_id = ?')->execute([$firma, $orderId]);
                        } elseif (($post[$campoFirma . '_borrar'] ?? '') === '1') {
                            $pdo->prepare('UPDATE mod_gt_ot_ordenes SET ' . $campoFirma . ' = NULL WHERE work_order_id = ?')->execute([$orderId]);
                        }
                    }
                    // Forma de pago y cobro: desde 1.7.0 se registran en la pestaña Cobro
                    // (mod_gt_cobros). Solo se tocan si alguien envía aún los campos antiguos.
                    if (array_key_exists('payment_status', $post) || array_key_exists('paid_amount', $post))
                    $pdo->prepare('UPDATE mod_gt_work_orders SET payment_method = ?, payment_status = ?, paid_amount = ?, paid_at = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?')
                        ->execute([
                            isset($metodos[$metodo]) ? $metodo : ($orden['payment_method'] ?? null),
                            isset($estadosPago[$estadoPago]) ? $estadoPago : (string) ($orden['payment_status'] ?? 'pending'),
                            $cobrado,
                            $estadoPago === 'paid' ? ((string) ($orden['paid_at'] ?? '') !== '' ? (string) $orden['paid_at'] : $ahora) : ($orden['paid_at'] ?? null),
                            $orderId,
                        ]);
                    if ($factura !== '' && $factura !== trim((string) ($flujo['cierre_factura_num'] ?? ''))) {
                        gtot_evento_taller($pdo, $orderId, 'payment', 'Factura registrada', 'Factura ' . $factura, false, $uid);
                    }
                    $pdo->commit();
                    $avisoVeh = gtot_cierre_a_vehiculo($pdo, $orderId, $uid);
                    if (!empty($post['entregar'])) {
                        // «Guardar y entregar»: con los datos ya guardados, pasa a la fase final.
                        $final = '';
                        foreach (gtot_fases($pdo) as $slugFase => $f) {
                            if (!empty($f['final'])) {
                                $final = $slugFase;
                            }
                        }
                        if ($final === '') {
                            return ['ok' => false, 'error' => 'Datos de cierre guardados, pero ninguna fase está marcada como final (Ajustes del flujo).'];
                        }
                        $r = gtot_cambiar_fase($pdo, $orderId, $final, '', $uid);
                        if (empty($r['ok'])) {
                            return ['ok' => false, 'error' => 'Datos de cierre guardados, pero aún no se puede entregar: ' . (string) ($r['error'] ?? '')];
                        }
                        return ['ok' => true, 'message' => 'Vehículo entregado. ' . (string) ($r['message'] ?? '') . $avisoVeh];
                    }
                    return ['ok' => true, 'message' => 'Datos de cierre guardados.' . $avisoVeh];

                case 'nota_guardar':
                    // Nota desde el historial de la orden: solo para el taller o también visible al cliente (portal).
                    $texto = gtot_txt($post, 'nota', 2000);
                    if ($texto === '') {
                        return ['ok' => false, 'error' => 'Escribe la nota.'];
                    }
                    $publica = (string) ($post['publica'] ?? '0') === '1';
                    gtot_evento_taller($pdo, $orderId, 'note', $publica ? 'Nota para el cliente' : 'Nota del taller', $texto, $publica, $uid);
                    return ['ok' => true, 'message' => $publica ? 'Nota añadida (la ve el cliente en el seguimiento).' : 'Nota añadida.'];

                case 'documento_subir':
                    $sub = gtot_subir_fichero($pdo, $orderId, $files['documento'] ?? null, gtot_txt($post, 'area', 20), $uid);
                    return $sub['ok'] ? ['ok' => true, 'message' => 'Documento subido.'] : $sub;

                case 'documento_eliminar':
                    $d = $pdo->prepare('SELECT * FROM mod_gt_ot_documentos WHERE id = ? AND work_order_id = ?');
                    $d->execute([(int) ($post['documento_id'] ?? 0), $orderId]);
                    $doc = $d->fetch(PDO::FETCH_ASSOC);
                    if (!is_array($doc)) {
                        return ['ok' => false, 'error' => 'El documento no pertenece a esta orden.'];
                    }
                    $pdo->prepare('DELETE FROM mod_gt_ot_documentos WHERE id = ?')->execute([(int) $doc['id']]);
                    $pdo->prepare('UPDATE mod_gt_ot_autorizaciones SET documento_id = NULL WHERE documento_id = ?')->execute([(int) $doc['id']]);
                    if (function_exists('app_module_upload_dir')) {
                        $dir = app_module_upload_dir('gestion_taller', 'ot_documentos');
                        $fich = rtrim((string) $dir, '/') . '/' . basename((string) $doc['ruta']);
                        if (is_file($fich)) {
                            @unlink($fich);
                        }
                    }
                    return ['ok' => true, 'message' => 'Documento eliminado.'];
            }
        } catch (GtStockException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            return ['ok' => false, 'error' => $e->getMessage()];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('[gestion_taller] gtot_accion ' . $op . ': ' . $e->getMessage());
            return ['ok' => false, 'error' => 'No se pudo completar la operación.'];
        }

        return ['ok' => false, 'error' => 'Operación no reconocida.'];
    }
}

if (!function_exists('gtot_tarea_tiempos')) {
    /**
     * Marcas de tiempo de una tarea al cambiar de estado: guarda cuándo empezó
     * (primera vez «en curso») y, al terminarla sin minutos reales, los calcula
     * del inicio (o del primer fichaje de la app) al fin. $realForm: minutos
     * tecleados en el formulario (null = vacío).
     * @return array{0:?string,1:?string,2:?int} [iniciada_at, completed_at, minutos_reales]
     */
    function gtot_tarea_tiempos(PDO $pdo, array $tarea, string $estado, string $ahora, ?int $realForm): array
    {
        $iniciada = (string) ($tarea['iniciada_at'] ?? '') !== '' ? (string) $tarea['iniciada_at'] : null;
        if ($iniciada === null && $estado === 'en_curso') {
            $iniciada = $ahora;
        }
        $completada = null;
        if ($estado === 'hecha') {
            $completada = (string) ($tarea['estado'] ?? '') === 'hecha' && (string) ($tarea['completed_at'] ?? '') !== '' ? (string) $tarea['completed_at'] : $ahora;
        }
        $real = $realForm ?? ((int) ($tarea['minutos_reales'] ?? 0) > 0 ? (int) $tarea['minutos_reales'] : null);
        if (($real === null || $real <= 0) && $completada !== null) {
            $ini = $iniciada;
            if ($ini === null) {
                try {
                    $f = $pdo->prepare('SELECT MIN(inicio) FROM mod_gt_tiempos WHERE tarea_id = ?');
                    $f->execute([(int) $tarea['id']]);
                    $ini = (string) ($f->fetchColumn() ?: '') ?: null;
                } catch (Throwable $e) {
                    $ini = null;
                }
            }
            $calc = gtot_minutos_entre($ini, $completada);
            if ($calc !== null) {
                $real = $calc;
            }
        }
        return [$iniciada, $completada, $real];
    }
}

if (!function_exists('gtot_imputar_mano_obra')) {
    /**
     * Tarea hecha con tiempo real → línea de mano de obra del taller (pestaña
     * Mano de obra de la orden y presupuesto). Si ya estaba imputada, actualiza
     * los minutos.
     */
    function gtot_imputar_mano_obra(PDO $pdo, int $orderId, int $tareaId, bool $imputar): bool
    {
        $t = $pdo->prepare('SELECT * FROM mod_gt_ot_tareas WHERE id = ? AND work_order_id = ?');
        $t->execute([$tareaId, $orderId]);
        $tarea = $t->fetch(PDO::FETCH_ASSOC);
        if (!is_array($tarea)) {
            return false;
        }
        $min = (int) ($tarea['minutos_reales'] ?? 0);
        $laborId = (int) ($tarea['labor_entry_id'] ?? 0);
        if ($laborId > 0) {
            if ($min > 0) {
                $pdo->prepare('UPDATE mod_gt_labor_entries SET concept = ?, minutes = ? WHERE id = ? AND work_order_id = ?')
                    ->execute([(string) $tarea['operacion'], $min, $laborId, $orderId]);
            }
            return false;
        }
        if (!$imputar || $min <= 0 || (string) $tarea['estado'] !== 'hecha') {
            return false;
        }
        // Tarifa del tipo de orden (Config Taller) o la general del flujo.
        require_once __DIR__ . '/tipos_taller.php';
        $ot = $pdo->prepare('SELECT order_type FROM mod_gt_work_orders WHERE id = ?');
        $ot->execute([$orderId]);
        $tarifa = gt_tarifa_hora($pdo, (string) ($ot->fetchColumn() ?: ''));
        $pdo->prepare('INSERT INTO mod_gt_labor_entries (work_order_id, concept, minutes, hourly_rate, is_public, created_at) VALUES (?, ?, ?, ?, 1, ?)')
            ->execute([$orderId, (string) $tarea['operacion'], $min, $tarifa, gtot_now()]);
        $pdo->prepare('UPDATE mod_gt_ot_tareas SET labor_entry_id = ? WHERE id = ?')->execute([(int) $pdo->lastInsertId(), $tareaId]);
        return true;
    }
}
