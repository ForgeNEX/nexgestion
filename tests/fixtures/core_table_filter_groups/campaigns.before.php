                <select id="campaign-grid-filter-status" data-core-select data-core-select-search="false" data-core-select-placeholder="Estado" class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                    <option value="">Todos los estados</option>
                    <?php foreach ($statusLabelMap as $statusValue => $statusLabel): ?>
                        <option value="<?php echo s($statusValue); ?>" <?php echo $statusFilter === $statusValue ? 'selected' : ''; ?>><?php echo s($statusLabel); ?></option>
                    <?php endforeach; ?>
                </select>
