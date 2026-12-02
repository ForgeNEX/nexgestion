<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

namespace App\SSE;

class EventStream
{
    public function __construct()
    {
        // Desactivar buffering de salida
        while (ob_get_level() > 0) {
            ob_end_flush();
        }

        header('Content-Type: text/event-stream');
        header('Cache-Control: no-cache');
        header('Connection: keep-alive');
        header('X-Accel-Buffering: no'); // Nginx: deshabilita proxy buffering

        if (function_exists('apache_setenv')) {
            @apache_setenv('no-gzip', '1');
        }
        @ini_set('zlib.output_compression', '0');
    }

    /**
     * Envía un evento SSE al cliente.
     *
     * @param string     $event Nombre del evento (el cliente usa hx-trigger="sse:nombre")
     * @param array      $data  Datos que se serializan como JSON
     * @param int|null   $id    ID del evento para resumir conexiones (Last-Event-ID)
     */
    public function send(string $event, array $data = [], ?int $id = null): void
    {
        if ($id !== null) {
            echo "id: {$id}\n";
        }
        echo "event: {$event}\n";
        echo 'data: ' . json_encode($data, JSON_UNESCAPED_UNICODE) . "\n\n";

        flush();
    }

    /**
     * Comentario de keep-alive (no dispara eventos en el cliente).
     */
    public function keepAlive(): void
    {
        echo ": ping\n\n";
        flush();
    }

    public function isAborted(): bool
    {
        return connection_aborted() === 1;
    }
}
