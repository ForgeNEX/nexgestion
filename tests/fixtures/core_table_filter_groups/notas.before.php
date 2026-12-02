            <div>
                <p class="label-mono text-[9px] text-secondary mb-2">Categoría</p>
                <div class="flex flex-wrap gap-2">
                    <?php $allCategoryQuery = $notesCategoryFilterQuery; $allCategoryQuery['category'] = ''; ?>
                    <button type="button" hx-get="router.php?<?php echo s(http_build_query($allCategoryQuery)); ?>" hx-target="#main-content" <?php echo ui_selected_attribute($categoryFilter === '', 'pressed'); ?> class="<?php echo ui_selectable_classes('chip'); ?> px-2 py-1 rounded-md border label-mono text-[9px]">Todas</button>
                    <?php foreach ($categoryMenuItems as $categoryMenuItem): ?>
                        <?php
                            $scopeKey = (string) ($categoryMenuItem['raw'] ?? 'General');
                            $scopeLabel = (string) ($categoryMenuItem['label'] ?? 'Sin categoría');
                            $scopeQuery = $notesCategoryFilterQuery;
                            $scopeQuery['category'] = $scopeKey;
                            $isScopeActive = strcasecmp($categoryFilter, $scopeKey) === 0;
                        ?>
                        <button type="button" hx-get="router.php?<?php echo s(http_build_query($scopeQuery)); ?>" hx-target="#main-content" <?php echo ui_selected_attribute($isScopeActive, 'pressed'); ?> class="<?php echo ui_selectable_classes('chip'); ?> px-2 py-1 rounded-md border label-mono text-[9px]"><?php echo s($scopeLabel); ?></button>
                    <?php endforeach; ?>
                </div>
            </div>
