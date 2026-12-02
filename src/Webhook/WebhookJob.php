<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

namespace App\Webhook;

use App\Queue\JobHandler;

/**
 * Job que ejecuta la entrega HTTP de un webhook pendiente.
 * Se encola automáticamente por WebhookDispatcher::fire().
 */
class WebhookJob implements JobHandler
{
    public function handle(array $payload): void
    {
        global $pdo;
        if (!isset($pdo)) {
            return;
        }

        $deliveryId = (int) ($payload['delivery_id'] ?? 0);
        if ($deliveryId <= 0) {
            return;
        }

        $dispatcher = new WebhookDispatcher($pdo);
        $dispatcher->retryDelivery($deliveryId);
    }
}
