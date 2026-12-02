CREATE TABLE IF NOT EXISTS mod_horeca_categories (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL,
    sort_order INTEGER NOT NULL DEFAULT 100,
    is_active INTEGER NOT NULL DEFAULT 1,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS mod_horeca_items (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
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
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (category_id) REFERENCES mod_horeca_categories(id) ON DELETE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_horeca_item_cat ON mod_horeca_items(category_id);

INSERT INTO mod_horeca_categories (name, sort_order) 
SELECT 'Entrantes', 10 WHERE NOT EXISTS (SELECT 1 FROM mod_horeca_categories);
INSERT INTO mod_horeca_categories (name, sort_order) 
SELECT 'Platos Principales', 20 WHERE NOT EXISTS (SELECT 1 FROM mod_horeca_categories WHERE sort_order = 20);
INSERT INTO mod_horeca_categories (name, sort_order) 
SELECT 'Bebidas', 30 WHERE NOT EXISTS (SELECT 1 FROM mod_horeca_categories WHERE sort_order = 30);
