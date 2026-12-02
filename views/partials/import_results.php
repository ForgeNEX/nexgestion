<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

/** @var array $results */
?>
<?php $dataport_import_ok = empty($results['errors']); ?>
<div data-dataport-import-result="1" data-dataport-import-ok="<?php echo $dataport_import_ok ? '1' : '0'; ?>" class="mb-6 animate-in slide-in-from-top-4 duration-500">
    <?php if (!empty($results['errors'])): ?>
        <div class="bg-red-50 border border-red-200 p-4 rounded-md mb-4">
            <p class="label-mono text-[10px] text-red-600 font-bold uppercase mb-2">Error de Sistema Detected</p>
            <ul class="list-disc list-inside text-[10px] text-red-500 label-mono">
                <?php foreach ($results['errors'] as $error): ?>
                    <li><?php echo s($error); ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <div class="bg-surface border <?php echo $dataport_import_ok ? 'border-tertiary/30' : 'border-red-200'; ?> p-4 rounded-md shadow-xs flex items-center justify-between">
        <div class="flex items-center gap-4">
            <div class="w-10 h-10 <?php echo $dataport_import_ok ? 'bg-tertiary/10 text-tertiary' : 'bg-red-50 text-red-600'; ?> rounded-xs flex items-center justify-center">
                <?php if ($dataport_import_ok): ?>
                    <svg class="w-5 h-5" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                <?php else: ?>
                    <svg class="w-5 h-5" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v3m0 4h.01M10.29 3.86l-7.82 13.5A2 2 0 004.2 20h15.6a2 2 0 001.73-3l-7.82-13.5a2 2 0 00-3.42 0z"></path></svg>
                <?php endif; ?>
            </div>
            <div>
                <p class="label-mono text-[10px] <?php echo $dataport_import_ok ? 'text-primary' : 'text-red-700'; ?> font-bold uppercase"><?php echo $dataport_import_ok ? 'Sincronización completada' : 'Sincronización con incidencias'; ?></p>
                <p class="label-mono text-[9px] text-secondary">
                    <?php echo (int) ($results['success'] ?? 0); ?> creados
                    · <?php echo (int) ($results['updated'] ?? 0); ?> actualizados
                    · <?php echo (int) ($results['skipped'] ?? 0); ?> omitidos
                </p>
            </div>
        </div>
        <div class="flex gap-4">
            <?php foreach ($results['files'] as $file): ?>
                <div class="text-right">
                    <p class="label-mono text-[8px] text-secondary uppercase"><?php echo s($file['name']); ?></p>
                    <p class="label-mono text-[10px] text-primary font-bold">+<?php echo (int) ($file['imported'] ?? 0); ?></p>
                    <?php if (isset($file['updated']) || isset($file['skipped']) || isset($file['processed'])): ?>
                        <p class="label-mono text-[8px] text-secondary">
                            U:<?php echo (int) ($file['updated'] ?? 0); ?>
                            · O:<?php echo (int) ($file['skipped'] ?? 0); ?>
                            · T:<?php echo (int) ($file['processed'] ?? 0); ?>
                        </p>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>
