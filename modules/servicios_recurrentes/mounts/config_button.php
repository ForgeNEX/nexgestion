<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/servicios_recurrentes/mounts/config_button.php
?>
<button
    hx-get="router.php?view=servicios_admin"
    hx-target="<?php echo s((string) ($module_mount_target ?? '#config-seccion')); ?>"
    hx-swap="<?php echo s((string) ($module_mount_swap ?? 'innerHTML')); ?>"
    class="w-full text-left px-4 py-3 rounded-md border border-secondary/10 hover:border-tertiary/40 hover:bg-neutral/30 transition-all label-mono text-[10px] text-primary"
>
    Servicios Recurrentes
</button>
