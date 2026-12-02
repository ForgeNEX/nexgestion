<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

/**
 * Política geo efectiva del módulo fichador.
 *
 * Regla contractual:
 * - Sin geolocalización obligatoria ni geocerca activa, el fichaje no se bloquea
 *   por ausencia de GPS ni por precisión insuficiente.
 * - Si la geocerca está activa, la captura de ubicación y la precisión vuelven
 *   a ser obligatorias para poder validar el perímetro.
 */

if (!function_exists('fichador_geo_policy_from_settings_row')) {
    function fichador_geo_policy_from_settings_row(?array $settingsRow): array
    {
        $geolocationRequired = (int) (($settingsRow['geolocation_required'] ?? 0)) === 1;
        $geofenceEnabled = (int) (($settingsRow['geofence_enabled'] ?? 0)) === 1;
        $captureRequired = $geolocationRequired || $geofenceEnabled;

        return [
            'geolocation_required' => $geolocationRequired,
            'max_accuracy_meters' => max(0, (int) (($settingsRow['max_accuracy_meters'] ?? 150))),
            'geofence_enabled' => $geofenceEnabled,
            'geofence_center_lat' => is_numeric((string) ($settingsRow['geofence_center_lat'] ?? '')) ? (float) $settingsRow['geofence_center_lat'] : null,
            'geofence_center_lng' => is_numeric((string) ($settingsRow['geofence_center_lng'] ?? '')) ? (float) $settingsRow['geofence_center_lng'] : null,
            'geofence_radius_meters' => max(0, (int) (($settingsRow['geofence_radius_meters'] ?? 150))),
            'geo_capture_required' => $captureRequired,
            'accuracy_required' => $captureRequired,
        ];
    }
}
