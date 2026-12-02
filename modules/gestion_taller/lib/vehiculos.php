<?php
/**
 * Ficha del vehículo con su historial (sección `gtv_*` de gestion_taller).
 *
 * Referencia de diseño: módulo `flota` (panel con KPIs y búsqueda, ficha por
 * secciones, historial de cambios), adaptado al taller y a cualquier vehículo:
 * turismos, motos, ciclomotores, bicicletas (también eléctricas), patinetes,
 * furgonetas, camiones, autocaravanas, quads, agrícolas y remolques.
 *
 * La tabla del taller `mod_gt_vehicles` no se toca: los datos técnicos viven en
 * `mod_gt_veh_ficha` (1:1) y el resto en `mod_gt_veh_*`. El historial se arma
 * leyendo las órdenes del taller y, si el taller usa «Orden de trabajo y flujo
 * operativo», también su diagnosis, tareas, factura y garantía. Sin esa sección
 * la ficha funciona igual con lo que haya.
 */

require_once __DIR__ . '/settings.php';
require_once __DIR__ . '/presupuesto_comun.php';

if (!function_exists('gtv_now')) {
    function gtv_now(): string
    {
        return date('Y-m-d H:i:s');
    }
}

/* ------------------------------------------------------------------ */
/* Catálogos                                                          */
/* ------------------------------------------------------------------ */

if (!function_exists('gtv_tipos')) {
    /**
     * Tipos de vehículo. Banderas: `matricula` (obligatoria), `motor`, `itv`,
     * `bici` (datos de bicicleta) y `bateria` (vehículos eléctricos ligeros).
     * @return array<string,array{label:string,icon:string,matricula:bool,motor:bool,itv:bool,bici:bool,bateria:bool}>
     */
    function gtv_tipos(): array
    {
        return [
            'turismo' => ['label' => 'Turismo', 'icon' => 'car', 'matricula' => true, 'motor' => true, 'itv' => true, 'bici' => false, 'bateria' => false],
            'furgoneta' => ['label' => 'Furgoneta / comercial', 'icon' => 'truck', 'matricula' => true, 'motor' => true, 'itv' => true, 'bici' => false, 'bateria' => false],
            'camion' => ['label' => 'Camión', 'icon' => 'truck', 'matricula' => true, 'motor' => true, 'itv' => true, 'bici' => false, 'bateria' => false],
            'autocaravana' => ['label' => 'Autocaravana / camper', 'icon' => 'caravan', 'matricula' => true, 'motor' => true, 'itv' => true, 'bici' => false, 'bateria' => false],
            'moto' => ['label' => 'Motocicleta', 'icon' => 'gauge', 'matricula' => true, 'motor' => true, 'itv' => true, 'bici' => false, 'bateria' => false],
            'ciclomotor' => ['label' => 'Ciclomotor / scooter', 'icon' => 'gauge', 'matricula' => true, 'motor' => true, 'itv' => true, 'bici' => false, 'bateria' => false],
            'quad' => ['label' => 'Quad / ATV', 'icon' => 'gauge', 'matricula' => true, 'motor' => true, 'itv' => true, 'bici' => false, 'bateria' => false],
            'agricola' => ['label' => 'Tractor / agrícola', 'icon' => 'tractor', 'matricula' => true, 'motor' => true, 'itv' => true, 'bici' => false, 'bateria' => false],
            'remolque' => ['label' => 'Remolque', 'icon' => 'container', 'matricula' => true, 'motor' => false, 'itv' => true, 'bici' => false, 'bateria' => false],
            'bicicleta' => ['label' => 'Bicicleta', 'icon' => 'bike', 'matricula' => false, 'motor' => false, 'itv' => false, 'bici' => true, 'bateria' => false],
            'bici_electrica' => ['label' => 'Bicicleta eléctrica', 'icon' => 'bike', 'matricula' => false, 'motor' => false, 'itv' => false, 'bici' => true, 'bateria' => true],
            'patinete' => ['label' => 'Patinete eléctrico (VMP)', 'icon' => 'zap', 'matricula' => false, 'motor' => false, 'itv' => false, 'bici' => false, 'bateria' => true],
            'otro' => ['label' => 'Otro', 'icon' => 'circle-dot', 'matricula' => false, 'motor' => true, 'itv' => false, 'bici' => false, 'bateria' => false],
        ];
    }
}

if (!function_exists('gtv_tipo')) {
    function gtv_tipo(?string $tipo): array
    {
        $t = gtv_tipos();
        return $t[(string) $tipo] ?? $t['turismo'];
    }
}

if (!function_exists('gtv_opciones')) {
    /** Listas cerradas de la ficha técnica. */
    function gtv_opciones(string $lista): array
    {
        return match ($lista) {
            'combustible' => ['gasolina' => 'Gasolina', 'diesel' => 'Diésel', 'hibrido' => 'Híbrido', 'hibrido_enchufable' => 'Híbrido enchufable', 'electrico' => 'Eléctrico', 'glp' => 'GLP', 'gnc' => 'GNC', 'hidrogeno' => 'Hidrógeno', 'sin_motor' => 'Sin motor (pedaleo)', 'otro' => 'Otro'],
            'cambio' => ['manual' => 'Manual', 'automatico' => 'Automático', 'secuencial' => 'Secuencial', 'cvt' => 'Variador (CVT)', 'monomarcha' => 'Monomarcha', 'desviador' => 'Desviador (bici)', 'buje' => 'Buje interno (bici)', 'sin' => 'Sin cambio'],
            'traccion' => ['delantera' => 'Delantera', 'trasera' => 'Trasera', 'total' => 'Total (4x4 / AWD)', 'cadena' => 'Cadena', 'correa' => 'Correa', 'cardan' => 'Cardán', 'buje_motor' => 'Motor en buje'],
            'distintivo' => ['cero' => '0 emisiones', 'eco' => 'ECO', 'c' => 'C', 'b' => 'B', 'sin' => 'Sin distintivo', 'no_aplica' => 'No aplica'],
            'uso' => ['particular' => 'Particular', 'profesional' => 'Profesional', 'empresa' => 'Empresa / flota', 'vtc' => 'VTC / taxi', 'autoescuela' => 'Autoescuela', 'alquiler' => 'Alquiler', 'reparto' => 'Reparto', 'competicion' => 'Competición', 'compraventa' => 'Compraventa'],
            'documento' => ['permiso_circulacion' => 'Permiso de circulación', 'ficha_tecnica' => 'Ficha técnica', 'itv' => 'ITV', 'seguro' => 'Seguro', 'factura_compra' => 'Factura de compra', 'garantia' => 'Garantía', 'foto' => 'Fotografía', 'informe' => 'Informe', 'otro' => 'Otro'],
            'km_origen' => ['recepcion' => 'Recepción', 'orden' => 'Orden de trabajo', 'manual' => 'Lectura manual', 'alta' => 'Alta del vehículo'],
            default => [],
        };
    }
}

if (!function_exists('gtv_campos_ficha')) {
    /**
     * Campos editables de la ficha técnica: clave => [etiqueta, tipo de control,
     * grupo]. Los grupos se muestran u ocultan según el tipo de vehículo.
     * Grupos: general, motor, itv, mantenimiento, bici, bateria, revisiones_fecha,
     * revisiones_km, carroceria, otros. Control `bool` = casilla (1 o NULL).
     */
    function gtv_campos_ficha(): array
    {
        return [
            'version' => ['Versión / acabado', 'text', 'general'],
            'uso' => ['Uso', 'select:uso', 'general'],
            'flota' => ['Empresa / flota', 'text', 'general'],
            'combustible' => ['Combustible / energía', 'select:combustible', 'motor'],
            'cilindrada_cc' => ['Cilindrada (cc)', 'int', 'motor'],
            'potencia_kw' => ['Potencia (kW)', 'dec', 'motor'],
            'potencia_cv' => ['Potencia (CV)', 'int', 'motor'],
            'cambio' => ['Cambio / transmisión', 'select:cambio', 'general'],
            'traccion' => ['Tracción / transmisión final', 'select:traccion', 'general'],
            'codigo_motor' => ['Código de motor', 'text', 'motor'],
            'fecha_matriculacion' => ['Primera matriculación', 'date', 'itv'],
            'itv_caducidad' => ['ITV válida hasta', 'date', 'itv'],
            'distintivo' => ['Distintivo ambiental', 'select:distintivo', 'itv'],
            'seguro_compania' => ['Aseguradora', 'text', 'general'],
            'seguro_poliza' => ['Nº de póliza', 'text', 'general'],
            'seguro_vencimiento' => ['Seguro vence', 'date', 'general'],
            'aceite_tipo' => ['Tipo de aceite', 'text', 'motor'],
            'aceite_capacidad' => ['Capacidad de aceite (l)', 'dec', 'motor'],
            'capacidades' => ['Otras capacidades (refrigerante, cambio, frenos…)', 'textarea', 'motor'],
            'neumatico_del' => ['Neumático delantero', 'text', 'mantenimiento'],
            'neumatico_tras' => ['Neumático trasero', 'text', 'mantenimiento'],
            'presiones' => ['Presiones', 'text', 'mantenimiento'],
            'correa_km' => ['Distribución cambiada a los (km)', 'int', 'motor'],
            'proximo_mant_fecha' => ['Próximo mantenimiento (fecha)', 'date', 'mantenimiento'],
            'proximo_mant_km' => ['Próximo mantenimiento (km)', 'int', 'mantenimiento'],
            'bici_talla' => ['Talla de cuadro', 'text', 'bici'],
            'bici_rueda' => ['Tamaño de rueda', 'text', 'bici'],
            'bici_grupo' => ['Grupo / transmisión', 'text', 'bici'],
            'bici_frenos' => ['Frenos', 'text', 'bici'],
            'bici_suspension' => ['Suspensión', 'text', 'bici'],
            'bateria_wh' => ['Batería (Wh)', 'int', 'bateria'],
            'bateria_voltaje' => ['Voltaje (V)', 'dec', 'bateria'],
            'bateria_serie' => ['Nº de serie de la batería', 'text', 'bateria'],
            'motor_asistencia' => ['Motor de asistencia / potencia', 'text', 'bateria'],
            'municipio' => ['Municipio', 'text', 'general'],
            'sermi_tipo' => ['SERMI · Tipo', 'text', 'general'],
            'sermi_version' => ['SERMI · Versión', 'text', 'general'],
            'sermi_variante' => ['SERMI · Variante', 'text', 'general'],
            'equipo_auxiliar' => ['Equipo auxiliar', 'bool', 'general'],
            'en_venta' => ['En venta', 'bool', 'general'],
            'ubicacion' => ['Ubicación', 'text', 'general'],
            'vendido' => ['Vendido', 'bool', 'general'],
            'numero_motor' => ['Nº de motor', 'text', 'motor'],
            'neumatico_marca' => ['Marca de neumáticos', 'text', 'mantenimiento'],
            'notas_tecnicas' => ['Notas técnicas', 'textarea', 'general'],
            // Próximas revisiones por fecha (ITV, mantenimiento y seguro ya tienen su campo arriba).
            'rev_aceite_fecha' => ['Aceite', 'date', 'revisiones_fecha'],
            'rev_filtros_fecha' => ['Filtros', 'date', 'revisiones_fecha'],
            'rev_correa_fecha' => ['Correa de distribución', 'date', 'revisiones_fecha'],
            'rev_liqfrenos_fecha' => ['Líquido de frenos', 'date', 'revisiones_fecha'],
            'rev_aa_fecha' => ['Aire acondicionado', 'date', 'revisiones_fecha'],
            'rev_tacografo_fecha' => ['Certificado del tacógrafo', 'date', 'revisiones_fecha'],
            'rev_ttee_fecha' => ['Autorización T.T.E.E.', 'date', 'revisiones_fecha'],
            'rev_gas_fecha' => ['Gas', 'date', 'revisiones_fecha'],
            'rev_refrigerante_fecha' => ['Refrigerante', 'date', 'revisiones_fecha'],
            // Próximas revisiones por km: último cambio (fecha y km) y próximo (km).
            'km_aceite_fecha' => ['Aceite · último cambio', 'date', 'revisiones_km'],
            'km_aceite_ult' => ['Aceite · km del último cambio', 'int', 'revisiones_km'],
            'km_aceite_prox' => ['Aceite · próximo (km)', 'int', 'revisiones_km'],
            'km_neumaticos_fecha' => ['Neumáticos · último cambio', 'date', 'revisiones_km'],
            'km_neumaticos_ult' => ['Neumáticos · km del último cambio', 'int', 'revisiones_km'],
            'km_neumaticos_prox' => ['Neumáticos · próximo (km)', 'int', 'revisiones_km'],
            'km_discos_fecha' => ['Discos de freno · último cambio', 'date', 'revisiones_km'],
            'km_discos_ult' => ['Discos de freno · km del último cambio', 'int', 'revisiones_km'],
            'km_discos_prox' => ['Discos de freno · próximo (km)', 'int', 'revisiones_km'],
            'km_liqfrenos_fecha' => ['Líquido de frenos · último cambio', 'date', 'revisiones_km'],
            'km_liqfrenos_ult' => ['Líquido de frenos · km del último cambio', 'int', 'revisiones_km'],
            'km_liqfrenos_prox' => ['Líquido de frenos · próximo (km)', 'int', 'revisiones_km'],
            'km_filtros_fecha' => ['Filtros · último cambio', 'date', 'revisiones_km'],
            'km_filtros_ult' => ['Filtros · km del último cambio', 'int', 'revisiones_km'],
            'km_filtros_prox' => ['Filtros · próximo (km)', 'int', 'revisiones_km'],
            'km_pastillas_fecha' => ['Pastillas de freno · último cambio', 'date', 'revisiones_km'],
            'km_pastillas_ult' => ['Pastillas de freno · km del último cambio', 'int', 'revisiones_km'],
            'km_pastillas_prox' => ['Pastillas de freno · próximo (km)', 'int', 'revisiones_km'],
            'km_aa_fecha' => ['Aire acondicionado · último cambio', 'date', 'revisiones_km'],
            'km_aa_ult' => ['Aire acondicionado · km del último cambio', 'int', 'revisiones_km'],
            'km_aa_prox' => ['Aire acondicionado · próximo (km)', 'int', 'revisiones_km'],
            // Mantenimiento: el próximo (km) ya es «Próximo mantenimiento (km)». Correa: el km del último cambio ya es «Distribución cambiada a los (km)».
            'km_mant_fecha' => ['Mantenimiento · último cambio', 'date', 'revisiones_km'],
            'km_mant_ult' => ['Mantenimiento · km del último cambio', 'int', 'revisiones_km'],
            'km_correa_fecha' => ['Correa · último cambio', 'date', 'revisiones_km'],
            'km_correa_prox' => ['Correa · próximo (km)', 'int', 'revisiones_km'],
            'carrocero' => ['Carrocero', 'text', 'carroceria'],
            'numero_fabricacion' => ['Nº de fabricación', 'text', 'carroceria'],
            'ref_pintura' => ['Ref. pintura', 'text', 'otros'],
            'filtro_aceite' => ['Filtro de aceite', 'text', 'otros'],
            'filtro_aire' => ['Filtro de aire', 'text', 'otros'],
            'filtro_polen' => ['Filtro de polen', 'text', 'otros'],
            'filtro_combustible' => ['Filtro de combustible', 'text', 'otros'],
            'radio' => ['Radio', 'text', 'otros'],
            'llave' => ['Llave', 'text', 'otros'],
            'inmovilizador' => ['Inmovilizador', 'text', 'otros'],
            'vehiculo_sustitucion' => ['Vehículo de sustitución (del taller)', 'bool', 'otros'],
        ];
    }
}

if (!function_exists('gtv_grupos')) {
    function gtv_grupos(): array
    {
        return [
            'general' => 'Datos generales',
            'motor' => 'Motor y fluidos',
            'itv' => 'Matriculación, ITV y emisiones',
            'mantenimiento' => 'Ruedas y mantenimiento',
            'bici' => 'Bicicleta',
            'bateria' => 'Batería y asistencia eléctrica',
            'revisiones_fecha' => 'Próximas revisiones por fecha',
            'revisiones_km' => 'Próximas revisiones por km',
            'carroceria' => 'Carrocería',
            'otros' => 'Otros datos',
        ];
    }
}

if (!function_exists('gtv_grupo_visible')) {
    function gtv_grupo_visible(string $grupo, string $tipo): bool
    {
        $t = gtv_tipo($tipo);
        return match ($grupo) {
            'motor', 'revisiones_fecha', 'revisiones_km', 'carroceria' => $t['motor'],
            'itv' => $t['itv'],
            'bici' => $t['bici'],
            'bateria' => $t['bateria'],
            default => true,
        };
    }
}

/* ------------------------------------------------------------------ */
/* Esquema                                                            */
/* ------------------------------------------------------------------ */

if (!function_exists('gtv_ensure_schema')) {
    /** Crea las tablas de la sección si faltan (bloque `gtv:inicio/fin` de install.*.sql). */
    function gtv_ensure_schema(PDO $pdo): void
    {
        static $hecho = false;
        if ($hecho) {
            return;
        }
        $hecho = true;
        $sqlite = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME)) === 'sqlite';
        $sql = (string) @file_get_contents(__DIR__ . '/../db/' . ($sqlite ? 'install.sqlite.sql' : 'install.mysql.sql'));
        $ini = strpos($sql, '-- ===== gtv:inicio');
        $fin = strpos($sql, '-- ===== gtv:fin');
        if ($ini === false || $fin === false) {
            return;
        }
        foreach (preg_split('/;\s*\R/', substr($sql, $ini, $fin - $ini)) ?: [] as $st) {
            $st = trim((string) preg_replace('/^\s*--.*$/m', '', $st));
            if ($st === '') {
                continue;
            }
            try {
                $pdo->exec($st);
            } catch (Throwable $e) {
                error_log('[gestion_taller] gtv_ensure_schema: ' . $e->getMessage());
            }
        }        gtv_ensure_columnas_ficha($pdo, $sqlite);
    }
}

if (!function_exists('gtv_ensure_columnas_ficha')) {
    /**
     * Añade a `mod_gt_veh_ficha` las columnas de los campos de la ficha que aún
     * no tenga (instalaciones anteriores a los campos nuevos). Tipo según el control.
     */
    function gtv_ensure_columnas_ficha(PDO $pdo, bool $sqlite): void
    {
        $tiene = [];
        try {
            if ($sqlite) {
                foreach ($pdo->query('PRAGMA table_info(mod_gt_veh_ficha)')->fetchAll(PDO::FETCH_ASSOC) ?: [] as $c) {
                    $tiene[strtolower((string) $c['name'])] = true;
                }
            } else {
                $st = $pdo->query("SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'mod_gt_veh_ficha'");
                foreach ($st ? ($st->fetchAll(PDO::FETCH_COLUMN) ?: []) : [] as $c) {
                    $tiene[strtolower((string) $c)] = true;
                }
            }
        } catch (Throwable $e) {
            return;
        }
        if ($tiene === []) {
            return;
        }
        foreach (gtv_campos_ficha() as $campo => [, $control]) {
            if (isset($tiene[$campo])) {
                continue;
            }
            $tipo = match (true) {
                $control === 'int' => $sqlite ? 'INTEGER' : 'INT',
                $control === 'dec' => $sqlite ? 'REAL' : 'DECIMAL(10,2)',
                $control === 'date' => $sqlite ? 'TEXT' : 'DATE',
                $control === 'bool' => $sqlite ? 'INTEGER' : 'TINYINT(1)',
                $control === 'textarea' => 'TEXT',
                str_starts_with($control, 'select:') => $sqlite ? 'TEXT' : 'VARCHAR(40)',
                default => $sqlite ? 'TEXT' : 'VARCHAR(190)',
            };
            try {
                $pdo->exec('ALTER TABLE mod_gt_veh_ficha ADD COLUMN ' . $campo . ' ' . $tipo . ' NULL');
            } catch (Throwable $e) {
                error_log('[gestion_taller] gtv_ensure_columnas_ficha ' . $campo . ': ' . $e->getMessage());
            }
        }
    }
}

if (!function_exists('gtv_tabla_existe')) {
    function gtv_tabla_existe(PDO $pdo, string $tabla): bool
    {
        static $cache = [];
        if (!isset($cache[$tabla])) {
            try {
                $pdo->query('SELECT 1 FROM ' . $tabla . ' LIMIT 1');
                $cache[$tabla] = true;
            } catch (Throwable $e) {
                $cache[$tabla] = false;
            }
        }
        return $cache[$tabla];
    }
}

/* ------------------------------------------------------------------ */
/* Utilidades                                                         */
/* ------------------------------------------------------------------ */

if (!function_exists('gtv_norm_matricula')) {
    function gtv_norm_matricula(string $m): string
    {
        return strtoupper((string) preg_replace('/[\s\-\.]+/', '', trim($m)));
    }
}

if (!function_exists('gtv_sql_norm')) {
    /** Expresión SQL que normaliza una matrícula igual que gtv_norm_matricula(). */
    function gtv_sql_norm(string $col): string
    {
        return "REPLACE(REPLACE(REPLACE(UPPER($col), ' ', ''), '-', ''), '.', '')";
    }
}

if (!function_exists('gtv_fecha')) {
    function gtv_fecha(?string $v, bool $hora = false): string
    {
        $v = trim((string) $v);
        if ($v === '') {
            return '—';
        }
        $ts = strtotime($v);
        return $ts ? date($hora ? 'd/m/Y H:i' : 'd/m/Y', $ts) : $v;
    }
}

if (!function_exists('gtv_dinero')) {
    function gtv_dinero(float $v): string
    {
        return number_format($v, 2, ',', '.') . ' €';
    }
}

if (!function_exists('gtv_km')) {
    function gtv_km($v): string
    {
        return $v === null || $v === '' ? '—' : number_format((int) $v, 0, ',', '.') . ' km';
    }
}

if (!function_exists('gtv_identificador')) {
    /** Cómo se nombra el vehículo: matrícula, o «Sin matrícula · nº bastidor/cuadro». */
    function gtv_identificador(array $v): string
    {
        if ((int) ($v['sin_matricula'] ?? 0) === 1) {
            $vin = trim((string) ($v['vin'] ?? ''));
            return $vin !== '' ? 'Nº ' . $vin : 'Sin matrícula';
        }
        return (string) ($v['plate'] ?? '');
    }
}

if (!function_exists('gtv_itv_estado')) {
    /** @return array{0:string,1:string} [texto, tono] */
    function gtv_itv_estado(?string $fecha, bool $aplica = true): array
    {
        if (!$aplica) {
            return ['No aplica', 'neutral'];
        }
        $fecha = trim((string) $fecha);
        if ($fecha === '') {
            return ['Sin dato', 'neutral'];
        }
        $dias = (int) floor((strtotime($fecha) - strtotime(date('Y-m-d'))) / 86400);
        if ($dias < 0) {
            return ['Caducada', 'danger'];
        }
        if ($dias <= 30) {
            return ['Vence en ' . $dias . ' días', 'warning'];
        }
        return ['Vigente', 'success'];
    }
}

if (!function_exists('gtv_tono_clases')) {
    function gtv_tono_clases(string $tono): string
    {
        return match ($tono) {
            'danger' => 'border-red-500/30 bg-red-500/10 text-red-700',
            'warning' => 'border-amber-500/30 bg-amber-500/10 text-amber-700',
            'success' => 'border-emerald-500/30 bg-emerald-500/10 text-emerald-700',
            'info' => 'border-tertiary/30 bg-tertiary/10 text-tertiary',
            default => 'border-secondary/20 bg-neutral/40 text-secondary',
        };
    }
}

/* ------------------------------------------------------------------ */
/* Lectura                                                            */
/* ------------------------------------------------------------------ */

if (!function_exists('gtv_vehiculo')) {
    /** Vehículo del taller + ficha técnica + propietario actual. */
    function gtv_vehiculo(PDO $pdo, int $id): ?array
    {
        gtv_ensure_schema($pdo);
        $sqls = [
            'SELECT v.*, c.name AS client_name, c.email AS client_email, c.phone AS client_phone, f.*, v.id AS id, v.created_at AS vehicle_created_at
             FROM mod_gt_vehicles v LEFT JOIN clients c ON c.id = v.client_id LEFT JOIN mod_gt_veh_ficha f ON f.vehicle_id = v.id WHERE v.id = ? LIMIT 1',
            'SELECT v.*, c.name AS client_name, c.email AS client_email, NULL AS client_phone, f.*, v.id AS id, v.created_at AS vehicle_created_at
             FROM mod_gt_vehicles v LEFT JOIN clients c ON c.id = v.client_id LEFT JOIN mod_gt_veh_ficha f ON f.vehicle_id = v.id WHERE v.id = ? LIMIT 1',
        ];
        foreach ($sqls as $sql) {
            try {
                $st = $pdo->prepare($sql);
                $st->execute([$id]);
                $row = $st->fetch(PDO::FETCH_ASSOC);
                if (!is_array($row)) {
                    return null;
                }
                $row['ficha_existe'] = $row['vehicle_id'] !== null;
                $row['tipo'] = (string) ($row['tipo'] ?? '') !== '' ? (string) $row['tipo'] : 'turismo';
                return $row;
            } catch (Throwable $e) {
                continue;
            }
        }
        return null;
    }
}

if (!function_exists('gtv_propietarios')) {
    /** Historial de propietarios (se inicia con el actual si aún no hay registros). */
    function gtv_propietarios(PDO $pdo, array $v): array
    {
        $id = (int) $v['id'];
        $st = $pdo->prepare('SELECT p.*, c.name AS client_name, u.name AS user_nombre FROM mod_gt_veh_propietarios p LEFT JOIN clients c ON c.id = p.client_id LEFT JOIN users u ON u.id = p.user_id WHERE p.vehicle_id = ? ORDER BY p.desde DESC, p.id DESC');
        $st->execute([$id]);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
        if ($rows === [] && (int) ($v['client_id'] ?? 0) > 0) {
            $desde = (string) ($v['vehicle_created_at'] ?? '') !== '' ? substr((string) $v['vehicle_created_at'], 0, 10) : date('Y-m-d');
            $pdo->prepare('INSERT INTO mod_gt_veh_propietarios (vehicle_id, client_id, desde, motivo, created_at) VALUES (?, ?, ?, ?, ?)')
                ->execute([$id, (int) $v['client_id'], $desde, 'Propietario al dar de alta el vehículo', gtv_now()]);
            $st->execute([$id]);
            $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
        }
        return $rows;
    }
}

if (!function_exists('gtv_conductores')) {
    function gtv_conductores(PDO $pdo, int $id): array
    {
        $st = $pdo->prepare('SELECT * FROM mod_gt_veh_conductores WHERE vehicle_id = ? ORDER BY nombre');
        $st->execute([$id]);
        return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }
}

if (!function_exists('gtv_documentos')) {
    function gtv_documentos(PDO $pdo, int $id): array
    {
        $st = $pdo->prepare('SELECT d.*, u.name AS user_nombre FROM mod_gt_veh_documentos d LEFT JOIN users u ON u.id = d.user_id WHERE d.vehicle_id = ? ORDER BY d.created_at DESC, d.id DESC');
        $st->execute([$id]);
        return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }
}

if (!function_exists('gtv_lecturas_km')) {
    /** Lecturas de km (más antigua primero) con la marca de incoherencia. */
    function gtv_lecturas_km(PDO $pdo, int $id): array
    {
        $st = $pdo->prepare('SELECT k.*, u.name AS user_nombre FROM mod_gt_veh_km k LEFT JOIN users u ON u.id = k.user_id WHERE k.vehicle_id = ? ORDER BY k.fecha ASC, k.id ASC');
        $st->execute([$id]);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $max = null;
        foreach ($rows as &$r) {
            // Misma fecha y hora: manda el orden de registro (id).
            $r['incoherente'] = $max !== null && (int) $r['km'] < $max;
            $r['max_previo'] = $max;
            $max = max((int) $r['km'], (int) ($max ?? 0));
        }
        unset($r);
        return $rows;
    }
}

if (!function_exists('gtv_actividad')) {
    function gtv_actividad(PDO $pdo, int $id): array
    {
        $st = $pdo->prepare('SELECT h.*, u.name AS user_nombre FROM mod_gt_veh_historial h LEFT JOIN users u ON u.id = h.user_id WHERE h.vehicle_id = ? ORDER BY h.created_at DESC, h.id DESC');
        $st->execute([$id]);
        return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }
}

if (!function_exists('gtv_actividad_add')) {
    function gtv_actividad_add(PDO $pdo, int $vehicleId, string $accion, string $resumen, array $cambios, ?int $userId): void
    {
        try {
            $pdo->prepare('INSERT INTO mod_gt_veh_historial (vehicle_id, accion, resumen, cambios_json, user_id, created_at) VALUES (?, ?, ?, ?, ?, ?)')
                ->execute([$vehicleId, $accion, mb_substr($resumen, 0, 255), $cambios !== [] ? json_encode($cambios, JSON_UNESCAPED_UNICODE) : null, $userId ?: null, gtv_now()]);
        } catch (Throwable $e) {
            error_log('[gestion_taller] gtv_actividad_add: ' . $e->getMessage());
        }
    }
}

if (!function_exists('gtv_km_registrar')) {
    /**
     * Guarda una lectura de km (recepción, orden de trabajo o manual) y sube el
     * km actual del vehículo si es mayor. Devuelve un aviso si es incoherente
     * (menor que una lectura anterior). La usan también Recepción y el flujo.
     */
    function gtv_km_registrar(PDO $pdo, int $vehicleId, ?int $orderId, int $km, string $origen, ?int $userId, ?string $fecha = null): string
    {
        if ($vehicleId <= 0 || $km <= 0) {
            return '';
        }
        try {
            gtv_ensure_schema($pdo);
            if ($orderId) {
                $ex = $pdo->prepare('SELECT id FROM mod_gt_veh_km WHERE vehicle_id = ? AND work_order_id = ? LIMIT 1');
                $ex->execute([$vehicleId, $orderId]);
                $prev = $ex->fetchColumn();
                if ($prev) {
                    $pdo->prepare('UPDATE mod_gt_veh_km SET km = ?, origen = ?, user_id = ? WHERE id = ?')->execute([$km, $origen, $userId ?: null, (int) $prev]);
                }
            }
            if (empty($prev)) {
                $pdo->prepare('INSERT INTO mod_gt_veh_km (vehicle_id, work_order_id, km, fecha, origen, user_id, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)')
                    ->execute([$vehicleId, $orderId ?: null, $km, $fecha ?? gtv_now(), $origen, $userId ?: null, gtv_now()]);
                $prev = (int) $pdo->lastInsertId();
            }
            // Lecturas anteriores o del mismo momento, sin contar la propia.
            $m = $pdo->prepare('SELECT MAX(km) FROM mod_gt_veh_km WHERE vehicle_id = ? AND id <> ? AND fecha <= ?');
            $m->execute([$vehicleId, (int) $prev, $fecha ?? gtv_now()]);
            $maxPrevio = (int) ($m->fetchColumn() ?: 0);
            $pdo->prepare('UPDATE mod_gt_vehicles SET mileage = ? WHERE id = ? AND (mileage IS NULL OR mileage < ?)')->execute([$km, $vehicleId, $km]);
            if ($maxPrevio > $km) {
                return 'Kilometraje incoherente: ' . gtv_km($km) . ' es menos que la lectura anterior (' . gtv_km($maxPrevio) . ').';
            }
        } catch (Throwable $e) {
            error_log('[gestion_taller] gtv_km_registrar: ' . $e->getMessage());
        }
        return '';
    }
}

if (!function_exists('gtv_historial')) {
    /**
     * Línea temporal del vehículo: una entrada por orden, más reciente primero,
     * con fecha, km, motivo, diagnosis, trabajos, piezas, importe, cobro,
     * factura, garantía y recomendaciones. $q filtra por texto en todo ello.
     */
    function gtv_historial(PDO $pdo, int $vehicleId, string $q = ''): array
    {
        $st = $pdo->prepare('SELECT o.*, c.name AS client_name, u.name AS assigned_user_name
                             FROM mod_gt_work_orders o
                             LEFT JOIN clients c ON c.id = o.client_id
                             LEFT JOIN users u ON u.id = o.assigned_user_id
                             WHERE o.vehicle_id = ? ORDER BY COALESCE(o.opened_at, o.created_at) DESC, o.id DESC');
        $st->execute([$vehicleId]);
        $ordenes = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
        if ($ordenes === []) {
            return [];
        }
        $ids = array_map(static fn ($o) => (int) $o['id'], $ordenes);
        $in = implode(',', array_fill(0, count($ids), '?'));
        $por = static function (string $sql) use ($pdo, $ids): array {
            $out = [];
            try {
                $s = $pdo->prepare($sql);
                $s->execute($ids);
                foreach ($s->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
                    $out[(int) $r['work_order_id']][] = $r;
                }
            } catch (Throwable $e) {
                // Tabla opcional ausente (p. ej. el taller no usa el flujo operativo).
            }
            return $out;
        };
        $uno = static function (array $grupos): array {
            $out = [];
            foreach ($grupos as $k => $filas) {
                $out[$k] = $filas[0];
            }
            return $out;
        };
        $piezas = $por("SELECT work_order_id, part_name, quantity, unit_price, supply_status, is_public FROM mod_gt_parts_used WHERE work_order_id IN ($in) ORDER BY id");
        $mano = $por("SELECT work_order_id, concept, minutes, hourly_rate, is_public FROM mod_gt_labor_entries WHERE work_order_id IN ($in) ORDER BY id");
        $hallazgos = $por("SELECT work_order_id, title, component_key, severity, status FROM mod_gt_work_order_findings WHERE work_order_id IN ($in) ORDER BY id");
        $estim = $uno($por("SELECT work_order_id, status, total_amount FROM mod_gt_estimates WHERE work_order_id IN ($in)"));
        $flujo = $uno($por("SELECT * FROM mod_gt_ot_ordenes WHERE work_order_id IN ($in)"));
        $tareas = $por("SELECT t.work_order_id, t.operacion, t.estado, t.minutos_reales, u.name AS responsable FROM mod_gt_ot_tareas t LEFT JOIN users u ON u.id = t.responsable_user_id WHERE t.work_order_id IN ($in) ORDER BY t.orden, t.id");
        $kms = $uno($por("SELECT work_order_id, km FROM mod_gt_veh_km WHERE work_order_id IN ($in) ORDER BY id DESC"));
        $docs = $por("SELECT work_order_id, id, nombre, ruta, area FROM mod_gt_ot_documentos WHERE work_order_id IN ($in)");
        $settings = gt_settings_get($pdo);

        $out = [];
        foreach ($ordenes as $o) {
            $oid = (int) $o['id'];
            $f = $flujo[$oid] ?? [];
            $km = $f['km_entrada'] ?? ($kms[$oid]['km'] ?? null);
            $diag = array_values(array_filter([
                trim((string) ($f['diag_causa'] ?? '')) !== '' ? 'Causa: ' . $f['diag_causa'] : '',
                trim((string) ($f['diag_codigos'] ?? '')) !== '' ? 'Códigos: ' . $f['diag_codigos'] : '',
            ]));
            foreach ($hallazgos[$oid] ?? [] as $h) {
                $diag[] = (string) $h['title'];
            }
            $trabajos = [];
            foreach ($tareas[$oid] ?? [] as $t) {
                if ((string) $t['estado'] === 'hecha') {
                    $trabajos[] = (string) $t['operacion'] . ((int) ($t['minutos_reales'] ?? 0) > 0 ? ' (' . (int) $t['minutos_reales'] . ' min)' : '');
                }
            }
            foreach ($mano[$oid] ?? [] as $l) {
                $trabajos[] = (string) $l['concept'] . ' (' . (int) $l['minutes'] . ' min)';
            }
            $trabajos = array_values(array_unique($trabajos));
            $pz = [];
            foreach ($piezas[$oid] ?? [] as $p) {
                if ((string) ($p['supply_status'] ?? '') === 'cancelled') {
                    continue;
                }
                $pz[] = (string) $p['part_name'] . ' × ' . rtrim(rtrim(number_format((float) $p['quantity'], 2, ',', ''), '0'), ',');
            }
            $mecanicos = array_values(array_unique(array_filter(array_merge(
                [(string) ($o['assigned_user_name'] ?? '')],
                array_map(static fn ($t) => (string) ($t['responsable'] ?? ''), $tareas[$oid] ?? [])
            ))));
            $importe = isset($estim[$oid]) ? (float) $estim[$oid]['total_amount'] : gt_presupuesto_totales($pdo, $oid, gt_presupuesto_iva_pct($pdo, $oid))['total'];
            $e = [
                'id' => $oid,
                'codigo' => (string) $o['public_code'],
                'fecha' => (string) ($o['opened_at'] ?? $o['created_at'] ?? ''),
                'entregada' => (string) ($o['closed_at'] ?? ''),
                'status' => (string) $o['status'],
                'status_label' => gt_status_label($settings, (string) $o['status']),
                'abierta' => (string) $o['status'] !== 'entregado',
                'cliente' => (string) ($o['client_name'] ?? ''),
                'km' => $km !== null ? (int) $km : null,
                'motivo' => (string) ($o['breakdown_reason'] ?? ''),
                'diagnosis' => $diag,
                'trabajos' => $trabajos,
                'piezas' => $pz,
                'mecanicos' => $mecanicos,
                'importe' => $importe,
                'presupuesto_estado' => (string) ($estim[$oid]['status'] ?? ''),
                'cobro' => (string) ($o['payment_status'] ?? ''),
                'cobrado' => $o['paid_amount'] !== null ? (float) $o['paid_amount'] : null,
                'factura' => trim((string) ($f['cierre_factura_num'] ?? '')),
                'factura_fecha' => (string) ($f['cierre_factura_fecha'] ?? ''),
                'sin_factura' => trim((string) ($f['cierre_sin_factura_motivo'] ?? '')),
                'garantia' => trim((string) ($f['cierre_garantia'] ?? '')),
                'recomendaciones' => trim((string) ($f['cierre_recomendaciones'] ?? '')),
                'proxima_fecha' => (string) ($f['cierre_proxima_fecha'] ?? ''),
                'proxima_km' => $f['cierre_proxima_km'] ?? null,
                'documentos' => $docs[$oid] ?? [],
                'en_flujo' => $f !== [],
            ];
            if ($q !== '') {
                $texto = mb_strtolower(implode(' ', [$e['codigo'], '#' . $oid, $e['motivo'], implode(' ', $e['diagnosis']), implode(' ', $e['trabajos']), implode(' ', $e['piezas']), $e['factura'], $e['garantia'], $e['recomendaciones'], $e['cliente'], implode(' ', $e['mecanicos']), (string) ($f['diag_pruebas'] ?? ''), (string) ($f['diag_mediciones'] ?? ''), (string) ($f['sintomas'] ?? ''), (string) ($o['general_notes'] ?? '')]), 'UTF-8');
                if (!str_contains($texto, mb_strtolower($q, 'UTF-8'))) {
                    continue;
                }
            }
            $out[] = $e;
        }
        return $out;
    }
}

if (!function_exists('gtv_resumen')) {
    /** Cifras de la ficha: visitas, gasto, última visita y orden abierta. */
    function gtv_resumen(array $historial): array
    {
        $gasto = 0.0;
        $abierta = null;
        foreach ($historial as $e) {
            if (!$e['abierta']) {
                $gasto += $e['cobrado'] ?? $e['importe'];
            } elseif ($abierta === null) {
                $abierta = $e;
            }
        }
        return [
            'visitas' => count($historial),
            'gasto' => round($gasto, 2),
            'ultima' => $historial[0]['fecha'] ?? '',
            'abierta' => $abierta,
        ];
    }
}

if (!function_exists('gtv_documentos_ordenes')) {
    /** Medios del core vinculados a las órdenes del vehículo (fotos de recepción, etc.). */
    function gtv_documentos_ordenes(PDO $pdo, int $vehicleId): array
    {
        try {
            $st = $pdo->prepare("SELECT m.id, m.original_name, m.path, m.created_at, o.id AS work_order_id
                                 FROM core_media m
                                 INNER JOIN mod_gt_work_orders o ON ((m.entity_type IN ('work_order', 'gt_work_order') AND m.entity_id = o.id)
                                     OR m.id IN (SELECT l.media_id FROM mod_gt_work_order_media l WHERE l.work_order_id = o.id))
                                 WHERE o.vehicle_id = ? ORDER BY m.created_at DESC");
            $st->execute([$vehicleId]);
            return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {
            return [];
        }
    }
}

/* ------------------------------------------------------------------ */
/* Listado                                                            */
/* ------------------------------------------------------------------ */

if (!function_exists('gtv_listado')) {
    /**
     * Vehículos con propietario, tipo, visitas, última visita y orden abierta.
     * Filtros: q (matrícula, bastidor, marca/modelo, cliente, teléfono, nº de
     * orden y nº de factura), tipo y kpi (en_taller, itv, mantenimiento, inactivos).
     */
    function gtv_listado(PDO $pdo, array $f, int $pagina, int $porPagina): array
    {
        gtv_ensure_schema($pdo);
        $tieneTel = true;
        try {
            $pdo->query('SELECT phone FROM clients LIMIT 1');
        } catch (Throwable $e) {
            $tieneTel = false;
        }
        $hoy = date('Y-m-d');
        $en30 = date('Y-m-d', strtotime('+30 days'));
        $hace1a = date('Y-m-d H:i:s', strtotime('-12 months'));
        $base = "FROM mod_gt_vehicles v
                 LEFT JOIN clients c ON c.id = v.client_id
                 LEFT JOIN mod_gt_veh_ficha f ON f.vehicle_id = v.id
                 LEFT JOIN (SELECT vehicle_id, COUNT(*) AS visitas, MAX(COALESCE(opened_at, created_at)) AS ultima,
                                   SUM(CASE WHEN status <> 'entregado' THEN 1 ELSE 0 END) AS abiertas
                            FROM mod_gt_work_orders GROUP BY vehicle_id) o ON o.vehicle_id = v.id";
        $where = [];
        $params = [];
        $q = trim((string) ($f['q'] ?? ''));
        if ($q !== '') {
            $like = '%' . $q . '%';
            $norm = '%' . gtv_norm_matricula($q) . '%';
            $conds = [gtv_sql_norm('v.plate') . ' LIKE ?', 'UPPER(COALESCE(v.vin, \'\')) LIKE UPPER(?)', "(COALESCE(v.brand, '') || ' ' || COALESCE(v.model, '')) LIKE ?", 'c.name LIKE ?',
                'EXISTS (SELECT 1 FROM mod_gt_work_orders ow WHERE ow.vehicle_id = v.id AND (ow.public_code LIKE ? OR CAST(ow.id AS CHAR) = ?))'];
            $params = array_merge($params, [$norm, $like, $like, $like, $like, ltrim($q, '#')]);
            if ($tieneTel) {
                $conds[] = "REPLACE(COALESCE(c.phone, ''), ' ', '') LIKE ?";
                $params[] = '%' . str_replace(' ', '', $q) . '%';
            }
            // DNI / NIE / CIF del cliente (la columna depende de la instalación del core).
            $colsCli = gt_table_columns($pdo, 'clients');
            foreach (['tax_id', 'nif', 'cif', 'dni', 'vat_number', 'document_number', 'fiscal_id'] as $colDoc) {
                if (isset($colsCli[$colDoc])) {
                    $conds[] = "REPLACE(REPLACE(UPPER(COALESCE(c.$colDoc, '')), '-', ''), ' ', '') LIKE ?";
                    $params[] = '%' . gtv_norm_matricula($q) . '%';
                }
            }
            // Nº de factura (preparación de factura o cierre del flujo) y nº de orden correlativo.
            foreach ([
                ['mod_gt_fact_ordenes', 'fx.factura_num LIKE ?'],
                ['mod_gt_ot_ordenes', 'fx.cierre_factura_num LIKE ?'],
                ['mod_gt_num_ordenes', 'fx.numero LIKE ?'],
            ] as [$tabla, $cond]) {
                if (gtv_tabla_existe($pdo, $tabla)) {
                    $conds[] = 'EXISTS (SELECT 1 FROM mod_gt_work_orders ox INNER JOIN ' . $tabla . ' fx ON fx.work_order_id = ox.id WHERE ox.vehicle_id = v.id AND ' . $cond . ')';
                    $params[] = $like;
                }
            }
            // Texto dentro del historial: notas, trabajos, piezas y referencias, códigos
            // de avería, diagnosis, tareas y recomendaciones (solo con 3+ caracteres).
            if (mb_strlen($q) >= 3) {
                $hist = [
                    ['mod_gt_work_orders', 'hx.id', "(hx.breakdown_reason LIKE ? OR hx.general_notes LIKE ? OR hx.intake_warning_lights LIKE ? OR hx.intake_visible_damage LIKE ?)", 4],
                    ['mod_gt_labor_entries', 'hx.work_order_id', 'hx.concept LIKE ?', 1],
                    ['mod_gt_parts_used', 'hx.work_order_id', "(hx.part_name LIKE ? OR COALESCE(hx.supplier_reference, '') LIKE ? OR COALESCE(hx.erp_product_sku, '') LIKE ?)", 3],
                    ['mod_gt_work_order_findings', 'hx.work_order_id', "(hx.title LIKE ? OR COALESCE(hx.description, '') LIKE ?)", 2],
                    ['mod_gt_ot_ordenes', 'hx.work_order_id', "(COALESCE(hx.diag_codigos, '') LIKE ? OR COALESCE(hx.diag_causa, '') LIKE ? OR COALESCE(hx.diag_pruebas, '') LIKE ? OR COALESCE(hx.diag_mediciones, '') LIKE ? OR COALESCE(hx.sintomas, '') LIKE ? OR COALESCE(hx.cierre_recomendaciones, '') LIKE ?)", 6],
                    ['mod_gt_ot_tareas', 'hx.work_order_id', "(hx.operacion LIKE ? OR COALESCE(hx.observaciones, '') LIKE ?)", 2],
                ];
                foreach ($hist as [$tabla, $colOrden, $cond, $n]) {
                    if (!gtv_tabla_existe($pdo, $tabla)) {
                        continue;
                    }
                    $conds[] = $tabla === 'mod_gt_work_orders'
                        ? 'EXISTS (SELECT 1 FROM mod_gt_work_orders hx WHERE hx.vehicle_id = v.id AND ' . $cond . ')'
                        : 'EXISTS (SELECT 1 FROM ' . $tabla . ' hx INNER JOIN mod_gt_work_orders ho ON ho.id = ' . $colOrden . ' WHERE ho.vehicle_id = v.id AND ' . $cond . ')';
                    array_push($params, ...array_fill(0, $n, $like));
                }
                if (gtv_tabla_existe($pdo, 'mod_gt_veh_recomendaciones')) {
                    $conds[] = "EXISTS (SELECT 1 FROM mod_gt_veh_recomendaciones rx WHERE rx.vehicle_id = v.id AND (rx.descripcion LIKE ? OR COALESCE(rx.detalle, '') LIKE ?))";
                    array_push($params, $like, $like);
                }
                $conds[] = "COALESCE(f.notas_tecnicas, '') LIKE ?";
                $params[] = $like;
            }
            $where[] = '(' . implode(' OR ', $conds) . ')';
        }
        $tipo = (string) ($f['tipo'] ?? '');
        if ($tipo !== '' && isset(gtv_tipos()[$tipo])) {
            $where[] = $tipo === 'turismo' ? "(f.tipo = ? OR f.tipo IS NULL OR f.tipo = '')" : 'f.tipo = ?';
            $params[] = $tipo;
        }
        $kpiConds = [
            'en_taller' => 'COALESCE(o.abiertas, 0) > 0',
            'itv' => "(f.itv_caducidad IS NOT NULL AND f.itv_caducidad <> '' AND f.itv_caducidad <= '$en30')",
            'mantenimiento' => "((f.proximo_mant_fecha IS NOT NULL AND f.proximo_mant_fecha <> '' AND f.proximo_mant_fecha <= '$en30') OR (COALESCE(f.proximo_mant_km, 0) > 0 AND COALESCE(v.mileage, 0) >= f.proximo_mant_km - 1000))",
            'seguro' => "(f.seguro_vencimiento IS NOT NULL AND f.seguro_vencimiento <> '' AND f.seguro_vencimiento <= '$en30')",
            'inactivos' => "(o.ultima IS NULL OR o.ultima < '$hace1a')",
        ];
        $whereSinKpi = $where;
        $kpi = (string) ($f['kpi'] ?? '');
        if (isset($kpiConds[$kpi])) {
            $where[] = $kpiConds[$kpi];
        }
        $w = $where !== [] ? ' WHERE ' . implode(' AND ', $where) : '';
        $sqlite = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME)) === 'sqlite';
        if (!$sqlite) {
            $w = str_replace("(COALESCE(v.brand, '') || ' ' || COALESCE(v.model, ''))", "CONCAT(COALESCE(v.brand, ''), ' ', COALESCE(v.model, ''))", $w);
        }
        $cnt = $pdo->prepare('SELECT COUNT(*) ' . $base . $w);
        $cnt->execute($params);
        $total = (int) $cnt->fetchColumn();

        // KPIs con los mismos filtros de búsqueda y tipo (cada tarjeta impone el suyo), como en flota.
        $kpis = ['todos' => 0];
        $wk = $whereSinKpi !== [] ? ' WHERE ' . implode(' AND ', $whereSinKpi) : '';
        if (!$sqlite) {
            $wk = str_replace("(COALESCE(v.brand, '') || ' ' || COALESCE(v.model, ''))", "CONCAT(COALESCE(v.brand, ''), ' ', COALESCE(v.model, ''))", $wk);
        }
        $sel = 'COUNT(*) AS todos';
        foreach ($kpiConds as $k => $c) {
            $sel .= ', SUM(CASE WHEN ' . $c . ' THEN 1 ELSE 0 END) AS ' . $k;
        }
        $kst = $pdo->prepare('SELECT ' . $sel . ' ' . $base . $wk);
        $kst->execute($params);
        $kpis = array_map('intval', (array) $kst->fetch(PDO::FETCH_ASSOC));

        $off = max(0, ($pagina - 1) * $porPagina);
        $sql = 'SELECT v.id, v.plate, v.vin, v.brand, v.model, v.model_year, v.mileage, v.client_id, c.name AS client_name,
                       f.tipo, f.version, f.sin_matricula, f.itv_caducidad, f.proximo_mant_fecha, f.vehicle_id AS ficha,
                       COALESCE(o.visitas, 0) AS visitas, o.ultima, COALESCE(o.abiertas, 0) AS abiertas '
            . $base . $w . ' ORDER BY COALESCE(o.abiertas, 0) DESC, o.ultima DESC, v.id DESC LIMIT ' . (int) $porPagina . ' OFFSET ' . (int) $off;
        $st = $pdo->prepare($sql);
        $st->execute($params);
        $filas = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];

        // Orden abierta de cada vehículo en taller (para enlazarla).
        $abiertas = [];
        $ids = array_map(static fn ($r) => (int) $r['id'], array_filter($filas, static fn ($r) => (int) $r['abiertas'] > 0));
        if ($ids !== []) {
            $a = $pdo->prepare("SELECT id, vehicle_id, status FROM mod_gt_work_orders WHERE status <> 'entregado' AND vehicle_id IN (" . implode(',', array_fill(0, count($ids), '?')) . ') ORDER BY id DESC');
            $a->execute($ids);
            foreach ($a->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
                $abiertas[(int) $r['vehicle_id']] ??= $r;
            }
        }
        foreach ($filas as &$r) {
            $r['tipo'] = (string) ($r['tipo'] ?? '') !== '' ? (string) $r['tipo'] : 'turismo';
            $r['orden_abierta'] = $abiertas[(int) $r['id']] ?? null;
        }
        unset($r);

        // Coincidencia exacta de matrícula: la ficha se puede abrir directamente.
        $exacta = null;
        if ($q !== '') {
            $e = $pdo->prepare('SELECT id FROM mod_gt_vehicles WHERE ' . gtv_sql_norm('plate') . ' = ? LIMIT 2');
            $e->execute([gtv_norm_matricula($q)]);
            $ids = $e->fetchAll(PDO::FETCH_COLUMN) ?: [];
            $exacta = count($ids) === 1 ? (int) $ids[0] : null;
        }
        return ['filas' => $filas, 'total' => $total, 'kpis' => $kpis, 'exacta' => $exacta];
    }
}

/* ------------------------------------------------------------------ */
/* Recomendaciones estructuradas                                      */
/* ------------------------------------------------------------------ */

if (!function_exists('gtv_urgencias')) {
    /** Urgencia de una recomendación: [etiqueta, tono]. */
    function gtv_urgencias(): array
    {
        return [
            'inmediata' => ['Inmediata (seguridad)', 'danger'],
            'pronto' => ['Pronto (menos de 1 mes)', 'warning'],
            'programada' => ['Programada (fecha o km)', 'info'],
            'seguimiento' => ['Vigilar en próximas visitas', 'neutral'],
        ];
    }
}

if (!function_exists('gtv_reco_estados')) {
    function gtv_reco_estados(): array
    {
        return ['pendiente' => 'Pendiente', 'en_orden' => 'En una orden', 'hecha' => 'Hecha', 'descartada' => 'Descartada por el cliente'];
    }
}

if (!function_exists('gtv_recomendaciones')) {
    /** Recomendaciones del vehículo; `vencida` si pasó la fecha o los km. */
    function gtv_recomendaciones(PDO $pdo, int $vehicleId, bool $soloPendientes = false, ?int $kmActual = null): array
    {
        try {
            $st = $pdo->prepare('SELECT r.*, u.name AS user_nombre FROM mod_gt_veh_recomendaciones r LEFT JOIN users u ON u.id = r.user_id WHERE r.vehicle_id = ?'
                . ($soloPendientes ? " AND r.estado = 'pendiente'" : '')
                . " ORDER BY CASE r.estado WHEN 'pendiente' THEN 0 ELSE 1 END, CASE r.urgencia WHEN 'inmediata' THEN 0 WHEN 'pronto' THEN 1 WHEN 'programada' THEN 2 ELSE 3 END, r.plazo_fecha, r.id DESC");
            $st->execute([$vehicleId]);
            $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {
            return [];
        }
        $hoy = date('Y-m-d');
        foreach ($rows as &$r) {
            $r['vencida'] = $r['estado'] === 'pendiente' && (
                ((string) ($r['plazo_fecha'] ?? '') !== '' && (string) $r['plazo_fecha'] <= $hoy)
                || ($kmActual !== null && (int) ($r['plazo_km'] ?? 0) > 0 && $kmActual >= (int) $r['plazo_km'])
            );
        }
        unset($r);
        return $rows;
    }
}

if (!function_exists('gtv_reco_marcar_en_orden')) {
    /** Recepción creó una orden desde una recomendación. */
    function gtv_reco_marcar_en_orden(PDO $pdo, int $recoId, int $orderId, int $vehicleId): void
    {
        try {
            $pdo->prepare("UPDATE mod_gt_veh_recomendaciones SET estado = 'en_orden', orden_creada_id = ?, updated_at = ? WHERE id = ? AND vehicle_id = ? AND estado = 'pendiente'")
                ->execute([$orderId, gtv_now(), $recoId, $vehicleId]);
        } catch (Throwable $e) {
            error_log('[gestion_taller] gtv_reco_marcar_en_orden: ' . $e->getMessage());
        }
    }
}

/* ------------------------------------------------------------------ */
/* Trabajos habituales (plantillas reutilizables)                      */
/* ------------------------------------------------------------------ */

if (!function_exists('gtv_trabajos')) {
    function gtv_trabajos(PDO $pdo, bool $soloActivos = true): array
    {
        try {
            gtv_ensure_schema($pdo);
            $rows = $pdo->query('SELECT * FROM mod_gt_trabajos_tipo' . ($soloActivos ? ' WHERE activo = 1' : '') . ' ORDER BY usos DESC, nombre')->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {
            return [];
        }
        foreach ($rows as &$r) {
            $r['mano_obra'] = json_decode((string) ($r['mano_obra_json'] ?? ''), true) ?: [];
            $r['piezas'] = json_decode((string) ($r['piezas_json'] ?? ''), true) ?: [];
            $min = 0;
            $imp = 0.0;
            foreach ($r['mano_obra'] as $l) {
                $min += (int) ($l['minutos'] ?? 0);
                $imp += ((int) ($l['minutos'] ?? 0) / 60) * (float) ($l['tarifa'] ?? 0);
            }
            foreach ($r['piezas'] as $p) {
                $imp += (float) ($p['cantidad'] ?? 0) * (float) ($p['precio'] ?? 0);
            }
            $r['minutos'] = $min;
            $r['importe'] = round($imp, 2);
        }
        unset($r);
        return $rows;
    }
}

if (!function_exists('gtv_trabajo_lineas_texto')) {
    /** Líneas «a | b | c» de un textarea → listas; y al revés para editar. */
    function gtv_trabajo_lineas_texto(string $texto, array $campos): array
    {
        $out = [];
        foreach (preg_split('/\R/', $texto) ?: [] as $linea) {
            $partes = array_map('trim', explode('|', $linea));
            if (($partes[0] ?? '') === '') {
                continue;
            }
            $fila = [];
            foreach ($campos as $i => [$campo, $tipo]) {
                $v = $partes[$i] ?? '';
                $fila[$campo] = $tipo === 'num' ? (float) str_replace(',', '.', preg_replace('/[^\d,\.]/', '', $v) ?: '0') : mb_substr($v, 0, 180);
            }
            $out[] = $fila;
        }
        return $out;
    }
}

if (!function_exists('gtv_orden_abierta')) {
    function gtv_orden_abierta(PDO $pdo, int $vehicleId): ?array
    {
        $st = $pdo->prepare("SELECT * FROM mod_gt_work_orders WHERE vehicle_id = ? AND status <> 'entregado' ORDER BY id DESC LIMIT 1");
        $st->execute([$vehicleId]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        return is_array($r) ? $r : null;
    }
}

if (!function_exists('gtv_aplicar_lineas')) {
    /**
     * Añade mano de obra y piezas a una orden abierta (y tareas del flujo si esa
     * sección existe). Lo usan «Aplicar trabajo habitual» y «Repetir trabajos».
     * @return array{ok:bool,error?:string,message?:string}
     */
    function gtv_aplicar_lineas(PDO $pdo, int $orderId, array $manoObra, array $piezas, string $origen, ?int $uid): array
    {
        $o = $pdo->prepare('SELECT status FROM mod_gt_work_orders WHERE id = ?');
        $o->execute([$orderId]);
        $status = $o->fetchColumn();
        if ($status === false) {
            return ['ok' => false, 'error' => 'La orden no existe.'];
        }
        if ((string) $status === 'entregado') {
            return ['ok' => false, 'error' => 'La orden está entregada: no admite trabajos nuevos.'];
        }
        $flujo = gtv_tabla_existe($pdo, 'mod_gt_ot_tareas');
        $ahora = gtv_now();
        if (is_file(__DIR__ . '/catalogo.php')) {
            require_once __DIR__ . '/catalogo.php';
            gtinv_ensure_schema($pdo);
        }
        $pdo->beginTransaction();
        try {
            $insL = $pdo->prepare('INSERT INTO mod_gt_labor_entries (work_order_id, concept, minutes, hourly_rate, is_public, created_at) VALUES (?, ?, ?, ?, 1, ?)');
            $insP = $pdo->prepare("INSERT INTO mod_gt_parts_used (work_order_id, part_name, quantity, unit_price, supplier_reference, supply_status, is_public, created_at, cat_pieza_id, unit_cost) VALUES (?, ?, ?, ?, ?, 'stock', 1, ?, ?, ?)");
            foreach ($manoObra as $l) {
                if (trim((string) ($l['concepto'] ?? '')) === '') {
                    continue;
                }
                $insL->execute([$orderId, (string) $l['concepto'], (int) ($l['minutos'] ?? 0), (float) ($l['tarifa'] ?? 0), $ahora]);
                if ($flujo) {
                    // Tarea pendiente enlazada a su línea de mano de obra (no se imputa dos veces).
                    $laborId = (int) $pdo->lastInsertId();
                    $orden = $pdo->prepare('SELECT COALESCE(MAX(orden), 0) + 1 FROM mod_gt_ot_tareas WHERE work_order_id = ?');
                    $orden->execute([$orderId]);
                    $pdo->prepare("INSERT INTO mod_gt_ot_tareas (work_order_id, operacion, estado, minutos_previstos, labor_entry_id, orden, created_by_user_id, created_at, updated_at) VALUES (?, ?, 'pendiente', ?, ?, ?, ?, ?, ?)")
                        ->execute([$orderId, (string) $l['concepto'], (int) ($l['minutos'] ?? 0) ?: null, $laborId, (int) $orden->fetchColumn(), $uid, $ahora, $ahora]);
                }
            }
            foreach ($piezas as $p) {
                if (trim((string) ($p['nombre'] ?? '')) === '') {
                    continue;
                }
                // Si la pieza está en el catálogo del taller, queda enlazada (stock y coste).
                $cat = function_exists('gtcat_buscar_por_ref_o_nombre') ? gtcat_buscar_por_ref_o_nombre($pdo, trim((string) ($p['referencia'] ?? '')), trim((string) $p['nombre'])) : null;
                $precio = (float) ($p['precio'] ?? 0);
                $insP->execute([$orderId, (string) $p['nombre'], max(0.01, (float) ($p['cantidad'] ?? 1)), $precio > 0 || $cat === null ? $precio : (float) $cat['pvp'], trim((string) ($p['referencia'] ?? '')) ?: null, $ahora, $cat !== null ? (int) $cat['id'] : null, $cat !== null ? gtcat_coste_referencia($pdo, $cat) : 0]);
            }
            $pdo->prepare("INSERT INTO mod_gt_work_order_events (work_order_id, event_type, title, description, is_public, created_by_user_id) VALUES (?, 'note', ?, ?, 0, ?)")
                ->execute([$orderId, 'Trabajos añadidos', $origen . ': ' . count($manoObra) . ' operación(es) y ' . count($piezas) . ' pieza(s).', $uid]);
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            error_log('[gestion_taller] gtv_aplicar_lineas: ' . $e->getMessage());
            return ['ok' => false, 'error' => 'No se pudieron añadir los trabajos.'];
        }
        return ['ok' => true, 'message' => $origen . ': ' . count($manoObra) . ' operación(es) y ' . count($piezas) . ' pieza(s) añadidas a la orden. Revisa el presupuesto antes de enviarlo.'];
    }
}
