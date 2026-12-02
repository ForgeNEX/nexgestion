<?php
/**
 * Copyright (c) 2026 ForgeNEX
 */

function horeca_ensure_schema(PDO $pdo): void
{
    $driver = strtolower((string) ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) ?? ''));

    if ($driver === 'sqlite') {
        $pdo->exec("CREATE TABLE IF NOT EXISTS mod_horeca_menus (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL,
            slug TEXT NOT NULL UNIQUE,
            tax_rate REAL NOT NULL DEFAULT 21.00,
            restaurant_name TEXT NOT NULL DEFAULT '',
            accent_color TEXT NOT NULL DEFAULT '#8c6b4a',
            header_bg_image TEXT NOT NULL DEFAULT '',
            header_svg_theme TEXT NOT NULL DEFAULT 'food',
            whatsapp_phone TEXT NOT NULL DEFAULT '',
            show_prices_with_tax INTEGER NOT NULL DEFAULT 1,
            is_active INTEGER NOT NULL DEFAULT 1,
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
        )");
        try { $pdo->exec("ALTER TABLE mod_horeca_menus ADD COLUMN header_bg_image TEXT NOT NULL DEFAULT ''"); } catch (Throwable $e) {}
        try { $pdo->exec("ALTER TABLE mod_horeca_menus ADD COLUMN header_svg_theme TEXT NOT NULL DEFAULT 'food'"); } catch (Throwable $e) {}
        $pdo->exec("CREATE TABLE IF NOT EXISTS mod_horeca_categories (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            menu_id INTEGER NOT NULL DEFAULT 1,
            name TEXT NOT NULL,
            sort_order INTEGER NOT NULL DEFAULT 100,
            is_active INTEGER NOT NULL DEFAULT 1,
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
        )");
        $pdo->exec("CREATE TABLE IF NOT EXISTS mod_horeca_items (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            menu_id INTEGER NOT NULL DEFAULT 1,
            category_id INTEGER NOT NULL,
            name TEXT NOT NULL,
            description TEXT NULL,
            price REAL NOT NULL DEFAULT 0.00,
            allergens TEXT NULL,
            image_path TEXT NULL,
            is_active INTEGER NOT NULL DEFAULT 1,
            is_sold_out INTEGER NOT NULL DEFAULT 0,
            sort_order INTEGER NOT NULL DEFAULT 100,
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
        )");
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_horeca_cat_menu ON mod_horeca_categories(menu_id)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_horeca_item_cat ON mod_horeca_items(category_id)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_horeca_item_menu ON mod_horeca_items(menu_id)');
    } else {
        $pdo->exec("CREATE TABLE IF NOT EXISTS mod_horeca_menus (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(150) NOT NULL,
            slug VARCHAR(160) NOT NULL,
            tax_rate DECIMAL(5,2) NOT NULL DEFAULT 21.00,
            restaurant_name VARCHAR(190) NOT NULL DEFAULT '',
            accent_color VARCHAR(20) NOT NULL DEFAULT '#8c6b4a',
            header_bg_image VARCHAR(600) NOT NULL DEFAULT '',
            header_svg_theme VARCHAR(40) NOT NULL DEFAULT 'food',
            whatsapp_phone VARCHAR(40) NOT NULL DEFAULT '',
            show_prices_with_tax TINYINT(1) NOT NULL DEFAULT 1,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uq_horeca_menu_slug (slug)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        try { $pdo->exec("ALTER TABLE mod_horeca_menus ADD COLUMN header_bg_image VARCHAR(600) NOT NULL DEFAULT '' AFTER accent_color"); } catch (Throwable $e) {}
        try { $pdo->exec("ALTER TABLE mod_horeca_menus ADD COLUMN header_svg_theme VARCHAR(40) NOT NULL DEFAULT 'food' AFTER header_bg_image"); } catch (Throwable $e) {}

        // Compatibilidad: añadir menu_id si el tenant viene del esquema antiguo.
        try { $pdo->exec('ALTER TABLE mod_horeca_categories ADD COLUMN menu_id INT UNSIGNED NOT NULL DEFAULT 1 AFTER id'); } catch (Throwable $e) {}
        try { $pdo->exec('ALTER TABLE mod_horeca_items ADD COLUMN menu_id INT UNSIGNED NOT NULL DEFAULT 1 AFTER id'); } catch (Throwable $e) {}

        // Índices/FK defensivos.
        try { $pdo->exec('CREATE INDEX idx_horeca_cat_menu ON mod_horeca_categories(menu_id)'); } catch (Throwable $e) {}
        try { $pdo->exec('CREATE INDEX idx_horeca_item_menu ON mod_horeca_items(menu_id)'); } catch (Throwable $e) {}
    }

    $exists = (int) ($pdo->query('SELECT COUNT(*) FROM mod_horeca_menus')->fetchColumn() ?: 0);
    if ($exists <= 0) {
        $stmt = $pdo->prepare('INSERT INTO mod_horeca_menus (name, slug, tax_rate, restaurant_name, accent_color, whatsapp_phone, show_prices_with_tax, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, 1)');
        $stmt->execute(['Carta Principal', 'menu-principal', 21.00, '', '#8c6b4a', '', 1]);
    }

    // Backfill menu_id null/0
    $defaultMenuId = (int) ($pdo->query('SELECT id FROM mod_horeca_menus ORDER BY id ASC LIMIT 1')->fetchColumn() ?: 1);
    try {
        $upd = $pdo->prepare('UPDATE mod_horeca_categories SET menu_id = :mid WHERE menu_id IS NULL OR menu_id = 0');
        $upd->execute([':mid' => $defaultMenuId]);
    } catch (Throwable $e) {}
    try {
        $upd = $pdo->prepare('UPDATE mod_horeca_items SET menu_id = :mid WHERE menu_id IS NULL OR menu_id = 0');
        $upd->execute([':mid' => $defaultMenuId]);
    } catch (Throwable $e) {}

    // Si existen categorías sin items.menu_id alineado, los heredamos de categoría.
    try {
        $rows = $pdo->query('SELECT i.id, c.menu_id FROM mod_horeca_items i JOIN mod_horeca_categories c ON c.id = i.category_id')->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $stmt = $pdo->prepare('UPDATE mod_horeca_items SET menu_id = :mid WHERE id = :id');
        foreach ($rows as $r) {
            $stmt->execute([':mid' => (int) ($r['menu_id'] ?? $defaultMenuId), ':id' => (int) ($r['id'] ?? 0)]);
        }
    } catch (Throwable $e) {}
}

function horeca_slugify(string $value): string
{
    $value = strtolower(trim($value));
    $value = preg_replace('/[^a-z0-9]+/', '-', $value) ?? '';
    $value = trim($value, '-');
    if ($value === '') {
        $value = 'carta-' . date('YmdHis');
    }
    return substr($value, 0, 160);
}
