-- SQL de instalación para MySQL
CREATE TABLE IF NOT EXISTS `peluqueria_canina_perros` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `cliente_id` INT NOT NULL,
    `nombre` VARCHAR(100) NOT NULL,
    `tipo_pelo` VARCHAR(50),
    `alergias` TEXT,
    `tamano` ENUM('pequeno', 'mediano', 'grande', 'gigante') DEFAULT 'mediano',
    `preferencias` TEXT,
    `productos_recomendados` TEXT,
    `en_peluqueria` TINYINT(1) DEFAULT 0,
    `estado` VARCHAR(40) NOT NULL DEFAULT 'espera',
    `public_token` VARCHAR(80) NULL,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    KEY `idx_pc_perros_cliente` (`cliente_id`),
    KEY `idx_pc_perros_shop` (`en_peluqueria`, `estado`),
    UNIQUE KEY `uk_pc_perros_public_token` (`public_token`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `peluqueria_canina_productos` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `nombre` VARCHAR(100) NOT NULL,
    `descripcion` TEXT,
    `precio` DECIMAL(10, 2) DEFAULT 0.00,
    `activo` TINYINT(1) NOT NULL DEFAULT 1,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    KEY `idx_pc_productos_activo` (`activo`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `peluqueria_canina_perro_productos` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `perro_id` INT UNSIGNED NOT NULL,
    `producto_id` INT UNSIGNED NOT NULL,
    `notas` VARCHAR(500) NULL,
    `aplicado_por` INT NULL,
    `aplicado_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_pc_pp_perro_fecha` (`perro_id`, `aplicado_at`),
    KEY `idx_pc_pp_producto` (`producto_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
