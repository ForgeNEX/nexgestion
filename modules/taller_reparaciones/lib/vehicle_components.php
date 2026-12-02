<?php

declare(strict_types=1);

if (!function_exists('tr_vehicle_component_catalog')) {
    /**
     * @return array<string, array{label:string, group:string, mesh:string, accent:string}>
     */
    function tr_vehicle_component_catalog(): array
    {
        return [
            'engine' => [
                'label' => 'Motor',
                'group' => 'powertrain',
                'mesh' => 'zone_engine',
                'accent' => 'danger',
            ],
            'transmission' => [
                'label' => 'Transmisión',
                'group' => 'powertrain',
                'mesh' => 'zone_transmission',
                'accent' => 'attention',
            ],
            'front_left_wheel' => [
                'label' => 'Rueda delantera izquierda',
                'group' => 'running_gear',
                'mesh' => 'zone_front_left_wheel',
                'accent' => 'warning',
            ],
            'front_right_wheel' => [
                'label' => 'Rueda delantera derecha',
                'group' => 'running_gear',
                'mesh' => 'zone_front_right_wheel',
                'accent' => 'warning',
            ],
            'rear_left_wheel' => [
                'label' => 'Rueda trasera izquierda',
                'group' => 'running_gear',
                'mesh' => 'zone_rear_left_wheel',
                'accent' => 'warning',
            ],
            'rear_right_wheel' => [
                'label' => 'Rueda trasera derecha',
                'group' => 'running_gear',
                'mesh' => 'zone_rear_right_wheel',
                'accent' => 'warning',
            ],
            'front_brakes' => [
                'label' => 'Frenos delanteros',
                'group' => 'running_gear',
                'mesh' => 'zone_front_brakes',
                'accent' => 'attention',
            ],
            'rear_brakes' => [
                'label' => 'Frenos traseros',
                'group' => 'running_gear',
                'mesh' => 'zone_rear_brakes',
                'accent' => 'attention',
            ],
            'front_bumper' => [
                'label' => 'Paragolpes delantero',
                'group' => 'bodywork',
                'mesh' => 'zone_front_bumper',
                'accent' => 'info',
            ],
            'rear_bumper' => [
                'label' => 'Paragolpes trasero',
                'group' => 'bodywork',
                'mesh' => 'zone_rear_bumper',
                'accent' => 'info',
            ],
            'hood' => [
                'label' => 'Capó',
                'group' => 'bodywork',
                'mesh' => 'zone_hood',
                'accent' => 'info',
            ],
            'roof' => [
                'label' => 'Techo',
                'group' => 'bodywork',
                'mesh' => 'zone_roof',
                'accent' => 'info',
            ],
            'left_front_door' => [
                'label' => 'Puerta delantera izquierda',
                'group' => 'bodywork',
                'mesh' => 'zone_left_front_door',
                'accent' => 'info',
            ],
            'right_front_door' => [
                'label' => 'Puerta delantera derecha',
                'group' => 'bodywork',
                'mesh' => 'zone_right_front_door',
                'accent' => 'info',
            ],
            'left_rear_door' => [
                'label' => 'Puerta trasera izquierda',
                'group' => 'bodywork',
                'mesh' => 'zone_left_rear_door',
                'accent' => 'info',
            ],
            'right_rear_door' => [
                'label' => 'Puerta trasera derecha',
                'group' => 'bodywork',
                'mesh' => 'zone_right_rear_door',
                'accent' => 'info',
            ],
            'windshield' => [
                'label' => 'Parabrisas',
                'group' => 'visibility',
                'mesh' => 'zone_windshield',
                'accent' => 'special',
            ],
            'front_lights' => [
                'label' => 'Luces delanteras',
                'group' => 'lighting',
                'mesh' => 'zone_front_lights',
                'accent' => 'attention',
            ],
            'rear_lights' => [
                'label' => 'Luces traseras',
                'group' => 'lighting',
                'mesh' => 'zone_rear_lights',
                'accent' => 'attention',
            ],
            'interior' => [
                'label' => 'Interior',
                'group' => 'cabin',
                'mesh' => 'zone_interior',
                'accent' => 'neutral',
            ],
            'underbody' => [
                'label' => 'Bajos',
                'group' => 'underside',
                'mesh' => 'zone_underbody',
                'accent' => 'special',
            ],
        ];
    }
}

if (!function_exists('tr_vehicle_component_keys')) {
    /** @return list<string> */
    function tr_vehicle_component_keys(): array
    {
        return array_keys(tr_vehicle_component_catalog());
    }
}

if (!function_exists('tr_vehicle_component_key_is_valid')) {
    function tr_vehicle_component_key_is_valid(string $componentKey): bool
    {
        return array_key_exists($componentKey, tr_vehicle_component_catalog());
    }
}

if (!function_exists('tr_vehicle_component_get')) {
    /** @return array{label:string, group:string, mesh:string, accent:string}|null */
    function tr_vehicle_component_get(string $componentKey): ?array
    {
        return tr_vehicle_component_catalog()[$componentKey] ?? null;
    }
}

if (!function_exists('tr_vehicle_normalize_color')) {
    function tr_vehicle_normalize_color(string $value, string $fallback = '#587083'): string
    {
        $candidate = strtolower(trim($value));
        if (preg_match('/^#[0-9a-f]{6}$/', $candidate) === 1) {
            return $candidate;
        }

        $normalizedFallback = strtolower(trim($fallback));
        return preg_match('/^#[0-9a-f]{6}$/', $normalizedFallback) === 1 ? $normalizedFallback : '#587083';
    }
}

if (!function_exists('tr_vehicle_finding_severity_options')) {
    /** @return array<string, string> */
    function tr_vehicle_finding_severity_options(): array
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

if (!function_exists('tr_vehicle_finding_status_options')) {
    /** @return array<string, string> */
    function tr_vehicle_finding_status_options(): array
    {
        return [
            'open' => 'Abierta',
            'in_progress' => 'En diagnóstico',
            'resolved' => 'Resuelta',
            'not_reproducible' => 'No reproducible',
        ];
    }
}
