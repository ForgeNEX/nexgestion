-- Esqueleto de modulo: esquema minimo de la entidad de ejemplo.
-- Una tabla por entidad y una tabla de ajustes clave/valor. El prefijo `plt_`
-- evita colisiones con el core y con otros modulos: un modulo nuevo cambia el
-- prefijo, no el resto de la forma.

CREATE TABLE IF NOT EXISTS plt_servicios (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    codigo VARCHAR(32) NOT NULL,
    nombre VARCHAR(160) NOT NULL,
    categoria VARCHAR(32) NOT NULL DEFAULT 'general',
    precio_cents INT NOT NULL DEFAULT 0,
    duracion_min SMALLINT UNSIGNED NOT NULL DEFAULT 30,
    activo TINYINT(1) NOT NULL DEFAULT 1,
    notas TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY plt_servicios_codigo (codigo),
    KEY plt_servicios_activo (activo, nombre)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS plt_ajustes (
    clave VARCHAR(64) NOT NULL,
    valor TEXT NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (clave)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
