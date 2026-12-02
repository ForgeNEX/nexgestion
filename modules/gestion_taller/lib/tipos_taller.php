<?php
/**
 * Recepción y mano de obra según el tipo de vehículo (1.7.0):
 *  - perfil de recepción por tipo (combustible o carga de batería, llaves, nº de
 *    bastidor / cuadro / serie, batería, matrícula);
 *  - plantillas de checklist de entrada por familia (coche, moto, bici, patinete,
 *    agrícola, remolque, otro), editables en Config Taller;
 *  - tarifa por hora del taller (por tipo de orden) y coste por hora (margen real).
 */

require_once __DIR__ . '/settings.php';
require_once __DIR__ . '/vehicle_components.php';

if (!function_exists('gt_tipos_vehiculo')) {
    /** Tipos de vehículo de la ficha (sección Vehículos) o, si no existe, uno genérico. */
    function gt_tipos_vehiculo(): array
    {
        if (!function_exists('gtv_tipos') && is_file(__DIR__ . '/vehiculos.php')) {
            require_once __DIR__ . '/vehiculos.php';
        }
        return function_exists('gtv_tipos') ? gtv_tipos() : ['turismo' => ['label' => 'Turismo', 'matricula' => true, 'motor' => true, 'itv' => true, 'bici' => false, 'bateria' => false]];
    }
}

if (!function_exists('gt_recepcion_perfil')) {
    /** Qué pide la recepción para este tipo de vehículo. */
    function gt_recepcion_perfil(?string $tipo): array
    {
        $tipos = gt_tipos_vehiculo();
        $t = $tipos[(string) $tipo] ?? $tipos['turismo'] ?? reset($tipos);
        $tipo = isset($tipos[(string) $tipo]) ? (string) $tipo : 'turismo';
        $electrico = !empty($t['bateria']);
        $sinMotor = empty($t['motor']);
        return [
            'tipo' => $tipo,
            'familia' => gt_vehicle_family($tipo),
            'matricula' => !empty($t['matricula']),
            // Nivel de combustible, o de carga para los eléctricos ligeros; nada en bici o remolque.
            'energia' => $electrico || !$sinMotor,
            'energia_label' => $electrico ? 'Carga de la batería' : 'Nivel de combustible',
            'llaves' => !in_array($tipo, ['bicicleta', 'bici_electrica', 'patinete', 'remolque'], true),
            'bateria' => $electrico,
            'vin_label' => !empty($t['bici']) ? 'Nº de cuadro' : ($tipo === 'patinete' ? 'Nº de serie' : 'VIN / bastidor'),
        ];
    }
}

if (!function_exists('gt_recepcion_presupuesto_opciones')) {
    /** RD 1457/1986, art. 14: el cliente tiene derecho a presupuesto previo; solo puede renunciar por escrito. */
    function gt_recepcion_presupuesto_opciones(): array
    {
        return [
            'solicita' => 'El cliente solicita presupuesto previo por escrito',
            'limite' => 'El cliente autoriza reparar sin nuevo presupuesto hasta un importe',
            'renuncia' => 'El cliente renuncia expresamente al presupuesto previo',
        ];
    }
}

if (!function_exists('gt_recepcion_piezas_opciones')) {
    /** Las piezas sustituidas se ponen a disposición del cliente salvo renuncia. */
    function gt_recepcion_piezas_opciones(): array
    {
        return [
            'entregar' => 'Entregar al cliente las piezas sustituidas',
            'renuncia' => 'El cliente renuncia a las piezas sustituidas (el taller las gestiona como residuo)',
        ];
    }
}

if (!function_exists('gt_recepcion_autorizaciones')) {
    /**
     * Autorizaciones que el cliente marca SÍ / NO en el resguardo de depósito.
     * columna => texto. `ocultos` lleva además el % y `piezas_usadas` el detalle.
     */
    function gt_recepcion_autorizaciones(): array
    {
        return [
            'acepta_desmontaje' => 'Acepto la realización de los trabajos consignados en el presupuesto y el desmontaje de los elementos conjuntos necesarios.',
            'ocultos_opcion' => 'Acepto reparar defectos ocultos hasta un % más de lo presupuestado.',
            'autoriza_conduccion' => 'Autorizo la conducción del vehículo fuera del taller cuando sea necesario para comprobar la reparación.',
            'piezas_usadas' => 'Autorizo el empleo de piezas usadas, reconstruidas o reacondicionadas.',
        ];
    }
}

if (!function_exists('gt_recepcion_autorizacion_texto')) {
    /** Texto de una autorización con su dato (porcentaje o detalle) ya puesto. */
    function gt_recepcion_autorizacion_texto(string $clave, array $o): string
    {
        $t = gt_recepcion_autorizaciones()[$clave] ?? '';
        if ($clave === 'ocultos_opcion') {
            $pct = (float) ($o['ocultos_pct'] ?? 0);
            return 'Acepto reparar defectos ocultos hasta un ' . ($pct > 0 ? rtrim(rtrim(number_format($pct, 2, ',', ''), '0'), ',') : '___') . ' % más de lo presupuestado.';
        }
        if ($clave === 'piezas_usadas' && trim((string) ($o['piezas_usadas_detalle'] ?? '')) !== '') {
            return 'Autorizo el empleo de piezas usadas, reconstruidas o reacondicionadas: ' . trim((string) $o['piezas_usadas_detalle']) . '.';
        }
        return $t;
    }
}

if (!function_exists('gt_checklist_plantillas_defecto')) {
    /** Checklist de entrada por familia de vehículo. */
    function gt_checklist_plantillas_defecto(): array
    {
        return [
            'coche' => gt_intake_checklist_options(),
            'moto' => [
                'documentacion' => 'Documentación', 'llaves' => 'Llaves', 'casco_baul' => 'Casco / baúl / alforjas',
                'testigos' => 'Testigos del cuadro', 'neumaticos' => 'Estado de neumáticos', 'carenado' => 'Carenado sin daños',
                'cadena' => 'Cadena / transmisión', 'luces' => 'Luces e intermitentes',
            ],
            'bici' => [
                'cuadro' => 'Cuadro sin fisuras', 'ruedas' => 'Ruedas centradas', 'frenos' => 'Frenos', 'cambio' => 'Cambio / desviadores',
                'luces' => 'Luces', 'accesorios' => 'Accesorios (bolsa, candado, bomba)', 'cargador' => 'Cargador entregado (eléctrica)', 'bateria' => 'Batería con carga (eléctrica)',
            ],
            'patinete' => [
                'cargador' => 'Cargador entregado', 'bateria' => 'Batería con carga', 'plegado' => 'Plegado / cierre', 'frenos' => 'Frenos',
                'neumaticos' => 'Neumáticos', 'luces' => 'Luces', 'display' => 'Display enciende', 'manillar' => 'Manillar sin holguras',
            ],
            'agricola' => [
                'documentacion' => 'Documentación', 'llaves' => 'Llaves', 'aceite' => 'Nivel de aceite', 'hidraulico' => 'Nivel del hidráulico',
                'aperos' => 'Aperos entregados', 'luces' => 'Luces y rotativo', 'neumaticos' => 'Neumáticos', 'cabina' => 'Cabina sin daños',
            ],
            'remolque' => [
                'documentacion' => 'Documentación', 'luces' => 'Luces y conector', 'enganche' => 'Enganche / cabezal', 'frenos' => 'Frenos',
                'neumaticos' => 'Neumáticos', 'lona' => 'Lona / caja',
            ],
            'otro' => [
                'documentacion' => 'Documentación', 'llaves' => 'Llaves / mandos', 'accesorios' => 'Accesorios entregados', 'danos' => 'Daños visibles revisados',
            ],
        ];
    }
}

if (!function_exists('gt_checklist_plantillas')) {
    /** Plantillas vigentes: las editadas en Config Taller o las de serie. */
    function gt_checklist_plantillas(PDO $pdo): array
    {
        $base = gt_checklist_plantillas_defecto();
        $conf = gt_settings_get($pdo)['checklists'] ?? [];
        foreach ($base as $fam => $def) {
            $lineas = is_array($conf[$fam] ?? null) ? $conf[$fam] : [];
            if ($lineas === []) {
                continue;
            }
            $out = [];
            foreach ($lineas as $label) {
                $label = trim((string) $label);
                if ($label === '') {
                    continue;
                }
                $out[gt_checklist_clave($label)] = mb_substr($label, 0, 80);
            }
            if ($out !== []) {
                $base[$fam] = $out;
            }
        }
        return $base;
    }
}

if (!function_exists('gt_checklist_clave')) {
    function gt_checklist_clave(string $label): string
    {
        $k = strtolower(strtr(trim($label), ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ñ' => 'n', 'Á' => 'a', 'É' => 'e', 'Í' => 'i', 'Ó' => 'o', 'Ú' => 'u', 'Ñ' => 'n']));
        $k = trim((string) preg_replace('/[^a-z0-9]+/', '_', $k), '_');
        return substr($k !== '' ? $k : 'item', 0, 40);
    }
}

if (!function_exists('gt_checklist_para')) {
    /**
     * Checklist de un tipo de vehículo. Si se pasa lo guardado en una orden, se
     * añaden las claves que ya no están en la plantilla (para no perderlas al verla).
     */
    function gt_checklist_para(PDO $pdo, ?string $tipo, array $guardado = []): array
    {
        $plantillas = gt_checklist_plantillas($pdo);
        $opts = $plantillas[gt_vehicle_family($tipo)] ?? $plantillas['coche'];
        $todas = array_merge(...array_values($plantillas));
        foreach ($guardado as $k => $v) {
            if ($k !== '_plantilla' && !isset($opts[$k])) {
                $opts[$k] = $todas[$k] ?? ucfirst(str_replace('_', ' ', (string) $k));
            }
        }
        return $opts;
    }
}

if (!function_exists('gt_tarifa_hora')) {
    /**
     * Tarifa por hora de la mano de obra: la del tipo de orden, la general del taller
     * o, si no se ha configurado, la de los ajustes del flujo operativo.
     */
    function gt_tarifa_hora(PDO $pdo, string $orderType = ''): float
    {
        $op = gt_settings_get($pdo)['operations'] ?? [];
        $porTipo = (float) ($op['tarifas'][$orderType] ?? 0);
        if ($porTipo > 0) {
            return $porTipo;
        }
        if (!function_exists('gtot_ajustes') && is_file(__DIR__ . '/orden_flujo.php')) {
            require_once __DIR__ . '/orden_flujo.php';
        }
        if (function_exists('gtot_ajustes')) {
            try {
                return (float) (gtot_ajustes($pdo)['tarifa_hora'] ?? 0);
            } catch (Throwable $e) {
            }
        }
        return 0.0;
    }
}

if (!function_exists('gt_coste_hora')) {
    /** Coste interno por hora (para el margen real de la analítica). */
    function gt_coste_hora(PDO $pdo): float
    {
        return (float) (gt_settings_get($pdo)['operations']['coste_hora'] ?? 0);
    }
}

if (!function_exists('gt_avisos_vehiculos')) {
    /**
     * Vehículos con ITV, seguro o mantenimiento vencidos o que vencen en los
     * próximos $dias días (o a menos de 1.000 km del mantenimiento): recordatorio
     * para el taller y oportunidad de contacto con el cliente.
     */
    function gt_avisos_vehiculos(PDO $pdo, int $dias = 30, int $limite = 50): array
    {
        $hasta = date('Y-m-d', strtotime('+' . $dias . ' days'));
        $desde = date('Y-m-d', strtotime('-60 days'));
        try {
            $st = $pdo->prepare("SELECT v.id, v.plate, v.brand, v.model, v.mileage, c.name AS cliente, c.phone AS telefono, c.email,
                    f.tipo, f.itv_caducidad, f.seguro_vencimiento, f.seguro_compania, f.proximo_mant_fecha, f.proximo_mant_km
                FROM mod_gt_veh_ficha f
                INNER JOIN mod_gt_vehicles v ON v.id = f.vehicle_id
                INNER JOIN clients c ON c.id = v.client_id
                WHERE (f.itv_caducidad BETWEEN ? AND ?) OR (f.seguro_vencimiento BETWEEN ? AND ?) OR (f.proximo_mant_fecha BETWEEN ? AND ?)
                   OR (COALESCE(f.proximo_mant_km, 0) > 0 AND COALESCE(v.mileage, 0) >= f.proximo_mant_km - 1000)
                ORDER BY v.id DESC LIMIT " . max(1, $limite));
            $st->execute([$desde, $hasta, $desde, $hasta, $desde, $hasta]);
            $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {
            return [];
        }
        $hoy = date('Y-m-d');
        $fmt = static fn (string $d): string => date('d/m/Y', strtotime($d));
        $out = [];
        foreach ($rows as $r) {
            $motivos = [];
            $prox = null;
            foreach (['itv_caducidad' => 'ITV', 'seguro_vencimiento' => 'Seguro', 'proximo_mant_fecha' => 'Mantenimiento'] as $k => $l) {
                $d = (string) ($r[$k] ?? '');
                if ($d !== '' && $d >= $desde && $d <= $hasta) {
                    $motivos[] = $l . ($d < $hoy ? ' vencido el ' : ' el ') . $fmt($d);
                    $prox = $prox === null || $d < $prox ? $d : $prox;
                }
            }
            if ((int) ($r['proximo_mant_km'] ?? 0) > 0 && (int) ($r['mileage'] ?? 0) >= (int) $r['proximo_mant_km'] - 1000) {
                $motivos[] = 'Mantenimiento a los ' . number_format((int) $r['proximo_mant_km'], 0, ',', '.') . ' km (lleva ' . number_format((int) $r['mileage'], 0, ',', '.') . ')';
                $prox ??= $hoy;
            }
            if ($motivos === []) {
                continue;
            }
            $tel = preg_replace('/[^0-9+]/', '', (string) ($r['telefono'] ?? ''));
            $wa = ltrim((string) $tel, '+');
            if ($wa !== '' && strlen($wa) === 9) {
                $wa = '34' . $wa;
            }
            $r['motivos'] = $motivos;
            $r['cuando'] = $prox;
            $r['vencido'] = $prox !== null && $prox < $hoy;
            $r['tel'] = $tel;
            $r['whatsapp'] = $wa !== '' ? 'https://wa.me/' . $wa . '?text=' . rawurlencode('Hola ' . $r['cliente'] . ', le recordamos desde el taller: ' . implode(', ', $motivos) . ' (' . trim((string) $r['plate'] . ' ' . $r['brand'] . ' ' . $r['model']) . '). ¿Quiere que le demos cita?') : '';
            $out[] = $r;
        }
        usort($out, static fn ($a, $b) => strcmp((string) $a['cuando'], (string) $b['cuando']));
        return $out;
    }
}
