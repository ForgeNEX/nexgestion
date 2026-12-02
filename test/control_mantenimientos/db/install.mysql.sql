CREATE TABLE IF NOT EXISTS cm_mantenimientos (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    equipo VARCHAR(160) NOT NULL,
    fecha DATE NOT NULL,
    tecnico VARCHAR(160) NOT NULL,
    coste_cents BIGINT UNSIGNED NOT NULL DEFAULT 0,
    estado VARCHAR(32) NOT NULL DEFAULT 'programado',
    notas TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY cm_mantenimientos_fecha (fecha),
    KEY cm_mantenimientos_estado (estado),
    KEY cm_mantenimientos_equipo (equipo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
