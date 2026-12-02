-- SQL de instalación para SQLite
CREATE TABLE IF NOT EXISTS `peluqueria_canina_perros` (
    `id` INTEGER PRIMARY KEY AUTOINCREMENT,
    `cliente_id` INTEGER NOT NULL,
    `nombre` TEXT NOT NULL,
    `tipo_pelo` TEXT,
    `alergias` TEXT,
    `tamano` TEXT CHECK(tamano IN ('pequeno', 'mediano', 'grande', 'gigante')) DEFAULT 'mediano',
    `preferencias` TEXT,
    `productos_recomendados` TEXT,
    `en_peluqueria` INTEGER DEFAULT 0,
    `estado` TEXT DEFAULT 'espera',
    `public_token` TEXT NULL,
    `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS `idx_pc_perros_cliente` ON `peluqueria_canina_perros` (`cliente_id`);
CREATE INDEX IF NOT EXISTS `idx_pc_perros_shop` ON `peluqueria_canina_perros` (`en_peluqueria`, `estado`);
CREATE UNIQUE INDEX IF NOT EXISTS `uk_pc_perros_public_token` ON `peluqueria_canina_perros` (`public_token`);

CREATE TABLE IF NOT EXISTS `peluqueria_canina_productos` (
    `id` INTEGER PRIMARY KEY AUTOINCREMENT,
    `nombre` TEXT NOT NULL,
    `descripcion` TEXT,
    `precio` REAL DEFAULT 0.00,
    `activo` INTEGER DEFAULT 1,
    `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS `idx_pc_productos_activo` ON `peluqueria_canina_productos` (`activo`);

CREATE TABLE IF NOT EXISTS `peluqueria_canina_perro_productos` (
    `id` INTEGER PRIMARY KEY AUTOINCREMENT,
    `perro_id` INTEGER NOT NULL,
    `producto_id` INTEGER NOT NULL,
    `notas` TEXT,
    `aplicado_por` INTEGER,
    `aplicado_at` DATETIME DEFAULT CURRENT_TIMESTAMP
);
