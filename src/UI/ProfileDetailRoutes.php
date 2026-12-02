<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

namespace App\UI;

/**
 * Compatibilidad de las antiguas fichas modeladas como modos de un listado.
 *
 * Sólo normaliza lecturas sin acción. Las mutaciones conservan sus endpoints
 * históricos para no alterar contratos POST, respuestas ni targets HTMX.
 */
final class ProfileDetailRoutes
{
    /** @var array<string,string> */
    private const LEGACY_TO_CANONICAL = [
        'clientes' => 'cliente_ficha',
        'prospectos' => 'prospecto_ficha',
    ];

    /**
     * @param array<string,mixed> $query
     * @return array<string,mixed>|null
     */
    public static function resolveLegacyGet(array $query): ?array
    {
        $view = strtolower(trim((string) ($query['view'] ?? '')));
        $mode = strtolower(trim((string) ($query['modo'] ?? '')));
        $action = strtolower(trim((string) ($query['action'] ?? '')));
        if ($mode !== 'detalle' || $action !== '' || !isset(self::LEGACY_TO_CANONICAL[$view])) {
            return null;
        }

        unset($query['view'], $query['modo']);
        $query = array_filter($query, static fn ($value): bool => !is_array($value));

        return array_merge(['view' => self::LEGACY_TO_CANONICAL[$view]], $query);
    }
}
