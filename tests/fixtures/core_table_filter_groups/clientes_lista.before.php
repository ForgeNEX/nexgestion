                <div>
                    <p class="label-mono text-[9px] text-secondary mb-2">Tipo de cliente</p>
                    <div class="ui-selectable-track inline-flex max-w-full flex-wrap items-center gap-1 rounded-md p-1">
                        <button hx-get="router.php?view=clientes&modo=lista&search=<?php echo $query_search; ?>&per_page=<?php echo $query_per_page; ?>&page=1&client_type=all&tag_id=<?php echo $query_tag_id; ?>&insight=<?php echo $query_insight; ?>" hx-target="#main-content" <?php echo ui_selected_attribute($client_type_filter === 'all', 'pressed'); ?> class="<?php echo ui_selectable_classes('segment'); ?> px-3 py-1.5 rounded-md label-mono text-[9px]">Todos (<?php echo (int) ($type_counts['all'] ?? 0); ?>)</button>
                        <button hx-get="router.php?view=clientes&modo=lista&search=<?php echo $query_search; ?>&per_page=<?php echo $query_per_page; ?>&page=1&client_type=empresa&tag_id=<?php echo $query_tag_id; ?>&insight=<?php echo $query_insight; ?>" hx-target="#main-content" <?php echo ui_selected_attribute($client_type_filter === 'empresa', 'pressed'); ?> class="<?php echo ui_selectable_classes('segment'); ?> px-3 py-1.5 rounded-md label-mono text-[9px]">Empresas (<?php echo (int) ($type_counts['empresa'] ?? 0); ?>)</button>
                        <button hx-get="router.php?view=clientes&modo=lista&search=<?php echo $query_search; ?>&per_page=<?php echo $query_per_page; ?>&page=1&client_type=persona&tag_id=<?php echo $query_tag_id; ?>&insight=<?php echo $query_insight; ?>" hx-target="#main-content" <?php echo ui_selected_attribute($client_type_filter === 'persona', 'pressed'); ?> class="<?php echo ui_selectable_classes('segment'); ?> px-3 py-1.5 rounded-md label-mono text-[9px]">Personas (<?php echo (int) ($type_counts['persona'] ?? 0); ?>)</button>
                    </div>
                </div>
                <div>
                    <p class="label-mono text-[9px] text-secondary mb-2">Insight rápido</p>
                    <div class="flex flex-wrap gap-2">
                        <?php foreach ($insight_filter_options as $insightOpt): ?>
                            <?php
                            $insightId = (string) ($insightOpt['id'] ?? 'all');
                            $insightLabel = (string) ($insightOpt['label'] ?? 'Insight');
                            $insightIsActive = $insight_filter === $insightId;
                            $insightClass = $insightIsActive
                                ? (string) ($insightOpt['active_class'] ?? 'bg-tertiary text-white border-tertiary')
                                : (string) ($insightOpt['inactive_class'] ?? 'bg-neutral text-secondary border-secondary/20');
                            ?>
                            <button
                                hx-get="router.php?view=clientes&modo=lista&search=<?php echo $query_search; ?>&per_page=<?php echo $query_per_page; ?>&page=1&client_type=<?php echo $query_client_type; ?>&tag_id=<?php echo $query_tag_id; ?>&insight=<?php echo urlencode($insightId); ?>"
                                hx-target="#main-content"
                                class="px-2 py-1 rounded-md border label-mono text-[9px] <?php echo s($insightClass); ?>"
                            ><?php echo s($insightLabel); ?></button>
                        <?php endforeach; ?>
                    </div>
                </div>
                <div>
                    <p class="label-mono text-[9px] text-secondary mb-2">Etiqueta</p>
                    <div class="flex flex-wrap gap-2">
                        <button hx-get="router.php?view=clientes&modo=lista&search=<?php echo $query_search; ?>&per_page=<?php echo $query_per_page; ?>&page=1&client_type=<?php echo $query_client_type; ?>&tag_id=0&insight=<?php echo $query_insight; ?>" hx-target="#main-content" <?php echo ui_selected_attribute($tag_filter_id === 0, 'pressed'); ?> class="<?php echo ui_selectable_classes('row'); ?> w-full text-left">Todas las etiquetas</button>
                        <?php foreach ($filter_tag_options as $tag_option): ?>
                            <?php $tagId = (int) ($tag_option['id'] ?? 0); if ($tagId <= 0) continue; ?>
                            <button
                                hx-get="router.php?view=clientes&modo=lista&search=<?php echo $query_search; ?>&per_page=<?php echo $query_per_page; ?>&page=1&client_type=<?php echo $query_client_type; ?>&tag_id=<?php echo $tagId; ?>&insight=<?php echo $query_insight; ?>"
                                hx-target="#main-content"
                                <?php echo ui_selected_attribute($tag_filter_id === $tagId, 'pressed'); ?> class="<?php echo ui_selectable_classes('row'); ?> w-full text-left"
                            >
                                <?php echo s((string) ($tag_option['name'] ?? 'Etiqueta')); ?> (<?php echo (int) ($tag_option['usage_total'] ?? 0); ?>)
                            </button>
                        <?php endforeach; ?>
                    </div>
                </div>
