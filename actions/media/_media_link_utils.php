<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

use App\Media\MediaLibrary;

if (!function_exists('media_link_resolve_id')) {
    function media_link_resolve_id(PDO $pdo, int $rawMediaId, int $viewerUserId, bool $isAdminGroup): int
    {
        if ($rawMediaId <= 0) {
            return 0;
        }

        $media = (new MediaLibrary($pdo, dirname(__DIR__, 2)))->findById($rawMediaId);
        if (!is_array($media)) {
            return 0;
        }

        $canView = (new MediaLibrary($pdo, dirname(__DIR__, 2)))
            ->canView($media, $viewerUserId, $isAdminGroup, false);

        return $canView ? $rawMediaId : 0;
    }
}
