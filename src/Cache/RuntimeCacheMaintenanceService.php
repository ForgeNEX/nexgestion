<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

declare(strict_types=1);

namespace App\Cache;

use App\Database\SchemaMetadataCache;

/**
 * Purga explícita de cachés regenerables del runtime de un tenant.
 *
 * No opera sobre sesiones web PHP, base de datos, medios, logs ni colas.
 * El proveedor PSR-16 sí aloja tokens bearer API/portal, por lo que una purga
 * completa invalida esas sesiones de dispositivo de forma intencionada.
 */
final class RuntimeCacheMaintenanceService
{
    /**
     * @return array{application:bool,schema:bool,apcu:bool|null,opcache:bool|null,filesystem:bool}
     */
    public static function clear(): array
    {
        $application = false;
        try {
            $application = \app_cache()->clear();
        } catch (\Throwable $exception) {
            throw new \RuntimeException('No se pudo limpiar la caché de aplicación.', 0, $exception);
        }

        if ($application !== true) {
            throw new \RuntimeException('La caché de aplicación no confirmó la limpieza.');
        }

        SchemaMetadataCache::invalidate();

        $apcu = null;
        if (function_exists('apcu_clear_cache')) {
            $apcu = @apcu_clear_cache();
        }

        $opcache = null;
        if (function_exists('opcache_reset')) {
            $opcache = @opcache_reset();
        }

        clearstatcache(true);

        return [
            'application' => true,
            'schema' => true,
            'apcu' => $apcu,
            'opcache' => $opcache,
            'filesystem' => true,
        ];
    }
}
