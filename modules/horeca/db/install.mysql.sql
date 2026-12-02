CREATE TABLE IF NOT EXISTS mod_horeca_categories (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(150) NOT NULL,
    sort_order INT NOT NULL DEFAULT 100,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_horeca_items (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    category_id INT UNSIGNED NOT NULL,
    name VARCHAR(200) NOT NULL,
    description TEXT NULL,
    price DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
    allergens VARCHAR(255) NULL COMMENT 'Lista separada por comas ej: gluten,lacteos,nueces',
    image_path VARCHAR(500) NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    is_sold_out TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Agotado',
    sort_order INT NOT NULL DEFAULT 100,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_horeca_item_cat (category_id),
    CONSTRAINT fk_horeca_item_cat FOREIGN KEY (category_id) REFERENCES mod_horeca_categories(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Seeds iniciales
INSERT INTO mod_horeca_categories (name, sort_order) 
SELECT 'Entrantes', 10 WHERE NOT EXISTS (SELECT 1 FROM mod_horeca_categories);
INSERT INTO mod_horeca_categories (name, sort_order) 
SELECT 'Platos Principales', 20 WHERE NOT EXISTS (SELECT 1 FROM mod_horeca_categories WHERE sort_order = 20);
INSERT INTO mod_horeca_categories (name, sort_order) 
SELECT 'Bebidas', 30 WHERE NOT EXISTS (SELECT 1 FROM mod_horeca_categories WHERE sort_order = 30);
