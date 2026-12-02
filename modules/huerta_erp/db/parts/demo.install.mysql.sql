-- huerta_erp · Datos de demostración: registro exacto de lo sembrado (tabla + id, clave o valor previo) para borrarlo sin rastro.
-- Paridad estricta con demo.install.sqlite.sql. Sin punto y coma dentro de literales.
CREATE TABLE IF NOT EXISTS tec_demo_registro (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    tabla VARCHAR(64) NOT NULL,
    registro_id INT NOT NULL DEFAULT 0,
    clave VARCHAR(190),
    accion VARCHAR(20) NOT NULL DEFAULT 'insert',
    datos TEXT,
    created_at DATETIME,
    KEY ix_tec_demo_reg_tabla (tabla, registro_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
