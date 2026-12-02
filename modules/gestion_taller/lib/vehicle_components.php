<?php

declare(strict_types=1);

if (!function_exists('gt_vehicle_family')) {
    /**
     * Familia de diagnóstico visual de un tipo de vehículo (mod_gt_veh_ficha.tipo).
     * Cada familia tiene su juego de zonas y su silueta en assets/js/vehicle_3d.js.
     */
    function gt_vehicle_family(?string $tipo): string
    {
        return match ((string) $tipo) {
            'moto', 'ciclomotor' => 'moto',
            'bicicleta', 'bici_electrica' => 'bici',
            'patinete' => 'patinete',
            'agricola' => 'agricola',
            'remolque' => 'remolque',
            'otro' => 'otro',
            default => 'coche', // turismo, furgoneta, camión, autocaravana, quad y fichas sin tipo
        };
    }
}

if (!function_exists('gt_vehicle_family_label')) {
    function gt_vehicle_family_label(string $familia): string
    {
        return [
            'coche' => 'Vista en planta',
            'moto' => 'Moto de perfil',
            'bici' => 'Bicicleta de perfil',
            'patinete' => 'Patinete de perfil',
            'agricola' => 'Tractor de perfil',
            'remolque' => 'Remolque en planta',
            'otro' => 'Vista genérica',
        ][$familia] ?? 'Vista en planta';
    }
}

if (!function_exists('gt_vehicle_component_catalogs')) {
    /**
     * Zonas por familia. Las claves compartidas (engine, transmission, front_brakes,
     * rear_brakes, front_lights, rear_lights…) significan lo mismo en todas; las del
     * coche son las históricas y no cambian (incidencias ya guardadas).
     * @return array<string, array<string, array{label:string, group:string, mesh:string, accent:string}>>
     */
    function gt_vehicle_component_catalogs(): array
    {
        $z = static fn (string $key, string $label, string $group, string $accent): array => [$key => ['label' => $label, 'group' => $group, 'mesh' => 'zone_' . $key, 'accent' => $accent]];
        $coche = array_merge(
            $z('engine', 'Motor', 'powertrain', 'danger'),
            $z('transmission', 'Transmisión', 'powertrain', 'attention'),
            $z('front_left_wheel', 'Rueda delantera izquierda', 'running_gear', 'warning'),
            $z('front_right_wheel', 'Rueda delantera derecha', 'running_gear', 'warning'),
            $z('rear_left_wheel', 'Rueda trasera izquierda', 'running_gear', 'warning'),
            $z('rear_right_wheel', 'Rueda trasera derecha', 'running_gear', 'warning'),
            $z('front_brakes', 'Frenos delanteros', 'running_gear', 'attention'),
            $z('rear_brakes', 'Frenos traseros', 'running_gear', 'attention'),
            $z('front_bumper', 'Paragolpes delantero', 'bodywork', 'info'),
            $z('rear_bumper', 'Paragolpes trasero', 'bodywork', 'info'),
            $z('hood', 'Capó', 'bodywork', 'info'),
            $z('roof', 'Techo', 'bodywork', 'info'),
            $z('left_front_door', 'Puerta delantera izquierda', 'bodywork', 'info'),
            $z('right_front_door', 'Puerta delantera derecha', 'bodywork', 'info'),
            $z('left_rear_door', 'Puerta trasera izquierda', 'bodywork', 'info'),
            $z('right_rear_door', 'Puerta trasera derecha', 'bodywork', 'info'),
            $z('windshield', 'Parabrisas', 'visibility', 'special'),
            $z('front_lights', 'Luces delanteras', 'lighting', 'attention'),
            $z('rear_lights', 'Luces traseras', 'lighting', 'attention'),
            $z('interior', 'Interior', 'cabin', 'neutral'),
            $z('underbody', 'Bajos', 'underside', 'special'),
        );
        $moto = array_merge(
            $z('engine', 'Motor', 'powertrain', 'danger'),
            $z('transmission', 'Transmisión (cadena / correa / cardán)', 'powertrain', 'attention'),
            $z('front_wheel', 'Rueda delantera', 'running_gear', 'warning'),
            $z('rear_wheel', 'Rueda trasera', 'running_gear', 'warning'),
            $z('front_brakes', 'Freno delantero', 'running_gear', 'attention'),
            $z('rear_brakes', 'Freno trasero', 'running_gear', 'attention'),
            $z('fork', 'Horquilla / suspensión', 'running_gear', 'warning'),
            $z('handlebar', 'Manillar y mandos', 'controls', 'info'),
            $z('fairing', 'Carenado', 'bodywork', 'info'),
            $z('fuel_tank', 'Depósito', 'bodywork', 'info'),
            $z('exhaust', 'Escape', 'powertrain', 'special'),
            $z('front_lights', 'Luces delanteras', 'lighting', 'attention'),
            $z('rear_lights', 'Luces traseras', 'lighting', 'attention'),
            $z('electronics', 'Electrónica / batería', 'electrical', 'special'),
        );
        $bici = array_merge(
            $z('frame', 'Cuadro', 'bodywork', 'info'),
            $z('fork', 'Horquilla / suspensión', 'running_gear', 'warning'),
            $z('front_wheel', 'Rueda delantera', 'running_gear', 'warning'),
            $z('rear_wheel', 'Rueda trasera', 'running_gear', 'warning'),
            $z('transmission', 'Transmisión (platos / cassette / cadena)', 'powertrain', 'attention'),
            $z('front_derailleur', 'Desviador delantero', 'powertrain', 'attention'),
            $z('rear_derailleur', 'Desviador trasero', 'powertrain', 'attention'),
            $z('front_brakes', 'Freno delantero', 'running_gear', 'attention'),
            $z('rear_brakes', 'Freno trasero', 'running_gear', 'attention'),
            $z('handlebar', 'Manillar / potencia', 'controls', 'info'),
            $z('saddle', 'Sillín / tija', 'controls', 'info'),
            $z('headset', 'Dirección', 'controls', 'info'),
        );
        $biciElectrica = array_merge($bici,
            $z('engine', 'Motor eléctrico', 'powertrain', 'danger'),
            $z('battery', 'Batería', 'electrical', 'special'),
            $z('display', 'Display / mando', 'electrical', 'special'),
            $z('sensor', 'Sensor (velocidad / par)', 'electrical', 'special'),
        );
        $patinete = array_merge(
            $z('deck', 'Plataforma / chasis', 'bodywork', 'info'),
            $z('front_wheel', 'Rueda delantera', 'running_gear', 'warning'),
            $z('rear_wheel', 'Rueda trasera', 'running_gear', 'warning'),
            $z('brakes', 'Freno', 'running_gear', 'attention'),
            $z('handlebar', 'Manillar / plegado', 'controls', 'info'),
            $z('engine', 'Motor', 'powertrain', 'danger'),
            $z('battery', 'Batería', 'electrical', 'special'),
            $z('controller', 'Controladora', 'electrical', 'special'),
            $z('display', 'Display', 'electrical', 'special'),
            $z('front_lights', 'Luz delantera', 'lighting', 'attention'),
            $z('rear_lights', 'Luz trasera', 'lighting', 'attention'),
        );
        $agricola = array_merge(
            $z('engine', 'Motor', 'powertrain', 'danger'),
            $z('transmission', 'Transmisión', 'powertrain', 'attention'),
            $z('hydraulics', 'Hidráulico', 'powertrain', 'attention'),
            $z('pto', 'Toma de fuerza (PTO)', 'powertrain', 'attention'),
            $z('three_point_hitch', 'Elevador de 3 puntos', 'implements', 'warning'),
            $z('front_wheel', 'Ruedas delanteras', 'running_gear', 'warning'),
            $z('rear_wheel', 'Ruedas traseras', 'running_gear', 'warning'),
            $z('brakes', 'Frenos', 'running_gear', 'attention'),
            $z('steering', 'Dirección', 'controls', 'info'),
            $z('cabin', 'Cabina', 'cabin', 'neutral'),
            $z('electrical', 'Sistema eléctrico', 'electrical', 'special'),
            $z('implements', 'Enganche / aperos', 'implements', 'warning'),
        );
        $remolque = array_merge(
            $z('chassis', 'Chasis', 'bodywork', 'info'),
            $z('axles', 'Ruedas / ejes', 'running_gear', 'warning'),
            $z('brakes', 'Frenos', 'running_gear', 'attention'),
            $z('rear_lights', 'Luces', 'lighting', 'attention'),
            $z('hitch', 'Enganche', 'implements', 'warning'),
            $z('cargo', 'Lona / caja', 'bodywork', 'info'),
        );
        $otro = array_merge(
            $z('chassis', 'Chasis / estructura', 'bodywork', 'info'),
            $z('engine', 'Motor (si aplica)', 'powertrain', 'danger'),
            $z('wheels', 'Ruedas', 'running_gear', 'warning'),
            $z('brakes', 'Frenos', 'running_gear', 'attention'),
            $z('electrical', 'Sistema eléctrico', 'electrical', 'special'),
            $z('other', 'Otros', 'other', 'neutral'),
        );
        return [
            'coche' => $coche,
            'moto' => $moto,
            'bici' => $bici,
            'bici_electrica' => $biciElectrica,
            'patinete' => $patinete,
            'agricola' => $agricola,
            'remolque' => $remolque,
            'otro' => $otro,
        ];
    }
}

if (!function_exists('gt_vehicle_component_catalog')) {
    /**
     * Zonas de diagnóstico del tipo de vehículo. Sin tipo (llamadas antiguas)
     * devuelve el juego del turismo, igual que siempre.
     * @return array<string, array{label:string, group:string, mesh:string, accent:string}>
     */
    function gt_vehicle_component_catalog(?string $tipo = null): array
    {
        $cat = gt_vehicle_component_catalogs();
        if ((string) $tipo === 'bici_electrica') {
            return $cat['bici_electrica'];
        }
        return $cat[gt_vehicle_family($tipo)] ?? $cat['coche'];
    }
}

if (!function_exists('gt_vehicle_component_keys')) {
    /** @return list<string> */
    function gt_vehicle_component_keys(?string $tipo = null): array
    {
        return array_keys(gt_vehicle_component_catalog($tipo));
    }
}

if (!function_exists('gt_vehicle_component_key_is_valid')) {
    function gt_vehicle_component_key_is_valid(string $componentKey, ?string $tipo = null): bool
    {
        return array_key_exists($componentKey, gt_vehicle_component_catalog($tipo));
    }
}

if (!function_exists('gt_vehicle_component_get')) {
    /** @return array{label:string, group:string, mesh:string, accent:string}|null */
    function gt_vehicle_component_get(string $componentKey, ?string $tipo = null): ?array
    {
        return gt_vehicle_component_catalog($tipo)[$componentKey] ?? null;
    }
}

if (!function_exists('gt_vehicle_component_label_any')) {
    /** Etiqueta de una zona en cualquier familia (para mostrar zonas heredadas). */
    function gt_vehicle_component_label_any(string $componentKey): string
    {
        foreach (gt_vehicle_component_catalogs() as $familia) {
            if (isset($familia[$componentKey])) {
                return (string) $familia[$componentKey]['label'];
            }
        }
        return $componentKey;
    }
}

if (!function_exists('gt_vehicle_tipo_de_orden')) {
    /** Tipo de vehículo de una orden (ficha técnica); «turismo» si el vehículo no tiene ficha. */
    function gt_vehicle_tipo_de_orden(PDO $pdo, int $orderId): string
    {
        try {
            $st = $pdo->prepare('SELECT f.tipo FROM mod_gt_work_orders o LEFT JOIN mod_gt_veh_ficha f ON f.vehicle_id = o.vehicle_id WHERE o.id = ?');
            $st->execute([$orderId]);
            $tipo = trim((string) ($st->fetchColumn() ?: ''));
            return $tipo !== '' ? $tipo : 'turismo';
        } catch (Throwable $e) {
            return 'turismo'; // sin la sección Vehículos instalada
        }
    }
}

if (!function_exists('gt_vehicle_normalize_color')) {
    function gt_vehicle_normalize_color(string $value, string $fallback = '#587083'): string
    {
        $candidate = strtolower(trim($value));
        if (preg_match('/^#[0-9a-f]{6}$/', $candidate) === 1) {
            return $candidate;
        }

        $normalizedFallback = strtolower(trim($fallback));
        return preg_match('/^#[0-9a-f]{6}$/', $normalizedFallback) === 1 ? $normalizedFallback : '#587083';
    }
}

if (!function_exists('gt_vehicle_finding_severity_options')) {
    /** @return array<string, string> */
    function gt_vehicle_finding_severity_options(): array
    {
        return [
            'info' => 'Informativa',
            'low' => 'Baja',
            'medium' => 'Media',
            'high' => 'Alta',
            'critical' => 'Crítica',
        ];
    }
}

if (!function_exists('gt_vehicle_finding_status_options')) {
    /** @return array<string, string> */
    function gt_vehicle_finding_status_options(): array
    {
        return [
            'open' => 'Abierta',
            'in_progress' => 'En diagnóstico',
            'resolved' => 'Resuelta',
            'not_reproducible' => 'No reproducible',
        ];
    }
}
