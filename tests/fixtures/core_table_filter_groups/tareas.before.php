        <select
            name="status"
            data-core-select
            data-core-select-search="false"
            data-core-select-placeholder="Estado"
            class="<?php echo ui_field_classes('select', 'md', 'auto'); ?>"
            hx-get="router.php?view=tareas"
            hx-trigger="change"
            hx-target="#main-content"
            hx-include="#tasks-filters"
        >
            <option value="" <?php echo $statusFilter === '' ? 'selected' : ''; ?>>Todos los estados</option>
            <?php foreach ($statusMeta as $statusKey => $meta): ?>
                <option value="<?php echo s($statusKey); ?>" <?php echo $statusFilter === $statusKey ? 'selected' : ''; ?>><?php echo s($meta['label']); ?></option>
            <?php endforeach; ?>
        </select>
        <select
            name="label_id"
            data-core-select
            data-core-select-placeholder="Etiqueta"
            class="<?php echo ui_field_classes('select', 'md', 'auto'); ?>"
            hx-get="router.php?view=tareas"
            hx-trigger="change"
            hx-target="#main-content"
            hx-include="#tasks-filters"
        >
            <option value="0">Todas las etiquetas</option>
            <?php foreach ($allLabels as $label): ?>
                <?php $labelId = (int) ($label['id'] ?? 0); ?>
                <option value="<?php echo $labelId; ?>" <?php echo $labelFilter === $labelId ? 'selected' : ''; ?>><?php echo s((string) ($label['name'] ?? 'Etiqueta')); ?></option>
            <?php endforeach; ?>
        </select>
        <select
            name="assignee_id"
            data-core-select
            data-core-select-placeholder="Asignado"
            class="<?php echo ui_field_classes('select', 'md', 'auto'); ?>"
            hx-get="router.php?view=tareas"
            hx-trigger="change"
            hx-target="#main-content"
            hx-include="#tasks-filters"
        >
            <option value="0">Todos los asignados</option>
            <?php foreach ($allUsers as $user): ?>
                <?php $userId = (int) ($user['id'] ?? 0); ?>
                <option value="<?php echo $userId; ?>" <?php echo $assigneeFilter === $userId ? 'selected' : ''; ?>><?php echo s((string) ($user['name'] ?? 'Usuario')); ?></option>
            <?php endforeach; ?>
        </select>
        <select
            name="category_id"
            data-core-select
            data-core-select-placeholder="Categoría"
            class="<?php echo ui_field_classes('select', 'md', 'auto'); ?>"
            hx-get="router.php?view=tareas"
            hx-trigger="change"
            hx-target="#main-content"
            hx-include="#tasks-filters"
        >
            <option value="0">Todas las categorías</option>
            <?php foreach ($taskCategories as $category): ?>
                <?php
                if ((int) ($category['is_active'] ?? 0) !== 1) { continue; }
                $catId = (int) ($category['id'] ?? 0);
                ?>
                <option value="<?php echo $catId; ?>" <?php echo $categoryFilter === $catId ? 'selected' : ''; ?>><?php echo s((string) ($category['name'] ?? 'Categoría')); ?></option>
            <?php endforeach; ?>
        </select>
